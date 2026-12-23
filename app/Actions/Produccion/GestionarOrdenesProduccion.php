<?php

namespace App\Actions\Produccion;

use App\Actions\Comercial\GestionarPedidos;
use App\Enums\EstadoActividadEmpleado;
use App\Enums\EstadoFabricacionPedido;
use App\Enums\EstadoOrdenProduccion;
use App\Enums\EstadoPedido;
use App\Enums\EstadoVersionReceta;
use App\Enums\TipoMovimientoInventario;
use App\Enums\TipoProducto;
use App\Models\ActividadEmpleado;
use App\Models\ArticuloInventario;
use App\Models\ConsumoOrdenProduccion;
use App\Models\EventoOrdenProduccion;
use App\Models\LineaPedido;
use App\Models\Maquina;
use App\Models\MovimientoInventario;
use App\Models\OrdenProduccion;
use App\Models\Pedido;
use App\Models\Receta;
use App\Models\User;
use App\Models\VersionReceta;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Costeo\CalculadoraCostoEstandar;
use App\Services\Costeo\CostoRealOrdenProduccion;
use App\Services\Inventario\ServicioInventario;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo de vida de la orden de producción (PRODUCTION.md §1.2, §3, §6 y reglas armonizadas de §10.2).
 *
 * - planificar: congela la versión activa (`VersionReceta::marcarUsada()`), guarda la instantánea del costo estándar
 *   y crea los consumos estimados por componente. Nunca se recalcula.
 * - liberar: aparta el material de cada consumo (`ServicioInventario::reservarParaOrden`, bajo bloqueo del artículo;
 *   descuenta lo reservado por pedidos y otras OP) y exige máquina asignada si la receta usa máquina. Si falta
 *   material no se aparta nada.
 * - iniciar: exige que toda máquina requerida esté disponible y emite los consumos (`consumo_produccion`, clave
 *   `op:{id}:consumo:{componente}` y piezas `:p{n}`) con `ServicioInventario::registrarSalidaRepartida`, que consume
 *   las reservas de la OP y reparte entre ubicaciones y lotes (FEFO). El sobrante de reservas se libera.
 * - registrarConsumoReal: ajusta la diferencia real − estimado (`op:{id}:ajuste:{componente}[:n]`); un sobrante
 *   reingresa al costo con el que salió y a las filas (ubicación y lote) de las que salió (`reintegrarEnOrigen`).
 * - terminar: entrada de producto terminado al costo capitalizable real (`op:{id}:entrada`); las piezas
 *   rechazadas salen como `merma` (`op:{id}:merma:{n}`). Guarda el costo real y actualiza el pedido.
 * - cancelar: antes de iniciar libera las reservas de material; en proceso exige
 *   `produccion.ordenes.cancelar_en_proceso`; los consumos no se borran: se reintegran a sus filas de origen y lo no
 *   recuperable sale como `merma` de esas mismas filas.
 *
 * Cada transición se registra en `eventos_orden_produccion` y en auditoría (trait `Auditable`).
 */
class GestionarOrdenesProduccion
{
    public function __construct(
        private readonly CalculadoraCostoEstandar $calculadora,
        private readonly CostoRealOrdenProduccion $costoReal,
        private readonly ServicioInventario $inventario,
        private readonly GestionarPedidos $pedidos,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @throws ValidationException
     */
    public function planificar(OrdenProduccion $orden, User $usuario): OrdenProduccion
    {
        return DB::transaction(function () use ($orden, $usuario): OrdenProduccion {
            $bloqueada = $this->bloquear($orden, EstadoOrdenProduccion::Planificada);
            $receta = Receta::query()->findOrFail($bloqueada->receta_id);

            /** @var VersionReceta|null $version */
            $version = VersionReceta::query()->where('receta_id', $receta->id)->where('estado', EstadoVersionReceta::Activa->value)->lockForUpdate()->first();

            if (! $receta->activo || $version === null) {
                throw ValidationException::withMessages(['receta' => 'La receta no tiene una versión activa: actívala antes de planificar.']);
            }

            $version->marcarUsada();
            $instantanea = $this->calculadora->calcular($version, $bloqueada->cantidad_planeada);
            $totales = $instantanea->totales;
            $estimados = [];

            foreach (['materiales', 'insumos', 'empaque', 'maquina', 'mano_obra', 'indirectos', 'otros', 'total'] as $concepto) {
                $estimados["costo_estimado_{$concepto}_centavos"] = $totales[$concepto] ?? null;
            }

            $maquinaPreferida = null;

            foreach ($instantanea->operaciones as $operacion) {
                if ($operacion['maquina_id'] !== null && Decimal::esPositivo((string) $operacion['horas_maquina'])) {
                    $maquinaPreferida = $operacion['maquina_id'];
                    break;
                }
            }

            foreach ($instantanea->componentes as $componente) {
                if ($componente['consumo'] === null) {
                    throw ValidationException::withMessages(['receta' => "La unidad del componente «{$componente['descripcion']}» no se puede convertir a la del artículo."]);
                }

                $consumo = new ConsumoOrdenProduccion;
                $consumo->forceFill([
                    'orden_produccion_id' => $bloqueada->id,
                    'componente_receta_id' => $componente['componente_receta_id'],
                    'articulo_inventario_id' => $componente['articulo_inventario_id'],
                    'tipo' => $componente['tipo'],
                    'cantidad_estimada' => $this->redondearCantidad((string) $componente['consumo']),
                    'costo_estimado_unitario_centavos' => Decimal::esPositivo((string) $componente['costo_centavos_por_unidad'])
                        ? Decimal::normalizar((string) $componente['costo_centavos_por_unidad'], Decimal::ESCALA_COSTO)
                        : null,
                    'costo_total_centavos' => 0,
                ])->save();
            }

            $bloqueada->forceFill([
                'version_receta_id' => $version->id,
                'instantanea_costo_estandar' => $instantanea->toArray(),
                'maquina_id' => $bloqueada->maquina_id ?? $maquinaPreferida,
                'planificada_en' => now(),
                ...$estimados,
            ]);

            return $this->transicionar($orden, $bloqueada, EstadoOrdenProduccion::Planificada, $usuario);
        });
    }

    /**
     * @throws ValidationException
     */
    public function liberar(OrdenProduccion $orden, User $usuario): OrdenProduccion
    {
        return DB::transaction(function () use ($orden, $usuario): OrdenProduccion {
            $bloqueada = $this->bloquear($orden, EstadoOrdenProduccion::EnCola);

            if ($this->requiereMaquina($bloqueada) && $bloqueada->maquina_id === null) {
                throw ValidationException::withMessages(['maquina_id' => 'Asigna una máquina: la receta tiene tiempo de máquina.']);
            }

            $this->apartarMaterial($bloqueada);

            $bloqueada->forceFill(['liberada_en' => now()]);

            return $this->transicionar($orden, $bloqueada, EstadoOrdenProduccion::EnCola, $usuario);
        });
    }

    /**
     * Asigna (o cambia) la máquina principal antes de iniciar. Debe ser del tipo de alguna operación de la receta.
     *
     * @throws ValidationException
     */
    public function asignarMaquina(OrdenProduccion $orden, Maquina $maquina, User $usuario): OrdenProduccion
    {
        return DB::transaction(function () use ($orden, $maquina): OrdenProduccion {
            /** @var OrdenProduccion $bloqueada */
            $bloqueada = OrdenProduccion::query()->lockForUpdate()->findOrFail($orden->id);

            if (! in_array($bloqueada->estado, [EstadoOrdenProduccion::Borrador, EstadoOrdenProduccion::Planificada, EstadoOrdenProduccion::EnCola], true)) {
                throw ValidationException::withMessages(['maquina_id' => 'La máquina solo se cambia antes de iniciar.']);
            }

            $tipos = collect($this->operacionesCongeladas($bloqueada))->pluck('tipo_maquina')->filter()->all();
            $maquina->loadMissing('tipo');

            if ($tipos !== [] && ! in_array($maquina->tipo->nombre, $tipos, true)) {
                throw ValidationException::withMessages(['maquina_id' => 'La máquina no es del tipo que pide la receta.']);
            }

            $bloqueada->forceFill(['maquina_id' => $maquina->id])->save();
            $orden->setRawAttributes($bloqueada->getAttributes(), true);

            return $orden;
        });
    }

    /**
     * @throws ValidationException
     */
    public function iniciar(OrdenProduccion $orden, User $usuario): OrdenProduccion
    {
        return DB::transaction(function () use ($orden, $usuario): OrdenProduccion {
            $bloqueada = $this->bloquear($orden, EstadoOrdenProduccion::EnProceso);
            $this->asegurarMaquinasDisponibles($bloqueada);

            foreach ($bloqueada->consumos()->get() as $consumo) {
                $piezas = $this->inventario->registrarSalidaRepartida(
                    articulo: $this->articulo($consumo),
                    almacen: $bloqueada->almacen,
                    tipo: TipoMovimientoInventario::ConsumoProduccion,
                    cantidad: $consumo->cantidad_estimada,
                    claveIdempotencia: "op:{$bloqueada->id}:consumo:{$consumo->componente_receta_id}",
                    origen: $bloqueada,
                    motivo: "Consumo de la orden {$bloqueada->folio}",
                    usuario: $usuario,
                    consumeReservasDe: $bloqueada,
                );

                $consumo->forceFill([
                    'costo_unitario_centavos' => $piezas[0]->costo_unitario,
                    'costo_total_centavos' => $this->costoConsumido($bloqueada, $consumo),
                ])->save();
            }

            // Lo apartado que no se consumió (redondeos, OP liberadas antes de las reservas) vuelve a estar disponible.
            $this->inventario->liberarReservasDeOrden($bloqueada, "Sobrante al iniciar la orden {$bloqueada->folio}");

            $bloqueada->forceFill(['iniciada_en' => now(), 'motivo_pausa' => null]);
            $resultado = $this->transicionar($orden, $bloqueada, EstadoOrdenProduccion::EnProceso, $usuario);
            $this->marcarPedidoEnFabricacion($bloqueada, $usuario);

            return $resultado;
        });
    }

    /**
     * @throws ValidationException
     */
    public function pausar(OrdenProduccion $orden, string $motivo, ?User $usuario = null): OrdenProduccion
    {
        return DB::transaction(function () use ($orden, $motivo, $usuario): OrdenProduccion {
            $bloqueada = $this->bloquear($orden, EstadoOrdenProduccion::Pausada);
            $bloqueada->forceFill(['motivo_pausa' => $motivo]);

            return $this->transicionar($orden, $bloqueada, EstadoOrdenProduccion::Pausada, $usuario, $motivo);
        });
    }

    /**
     * @throws ValidationException
     */
    public function reanudar(OrdenProduccion $orden, User $usuario): OrdenProduccion
    {
        return DB::transaction(function () use ($orden, $usuario): OrdenProduccion {
            $bloqueada = $this->bloquear($orden, EstadoOrdenProduccion::EnProceso);

            if ($bloqueada->estado !== EstadoOrdenProduccion::Pausada) {
                throw ValidationException::withMessages(['estado' => 'Solo se reanuda una orden pausada.']);
            }

            $this->asegurarMaquinasDisponibles($bloqueada);
            $bloqueada->forceFill(['motivo_pausa' => null]);

            return $this->transicionar($orden, $bloqueada, EstadoOrdenProduccion::EnProceso, $usuario);
        });
    }

    /**
     * Captura el consumo real por componente durante el proceso. Cada cambio genera solo la diferencia: repetir la
     * misma cantidad no crea movimientos.
     *
     * @param  array<int, string>  $cantidades  consumo_id => cantidad real (unidad del artículo)
     *
     * @throws ValidationException
     */
    public function registrarConsumoReal(OrdenProduccion $orden, array $cantidades, User $usuario): OrdenProduccion
    {
        return DB::transaction(function () use ($orden, $cantidades, $usuario): OrdenProduccion {
            /** @var OrdenProduccion $bloqueada */
            $bloqueada = OrdenProduccion::query()->with('almacen')->lockForUpdate()->findOrFail($orden->id);

            if (! $bloqueada->estado->admiteAvance()) {
                throw ValidationException::withMessages(['estado' => 'El consumo real se registra con la orden en proceso o pausada.']);
            }

            $this->ajustarConsumos($bloqueada, $cantidades, $usuario);
            $orden->setRawAttributes($bloqueada->getAttributes(), true);

            return $orden;
        });
    }

    /**
     * Fin de la fabricación: unidades producidas y consumo real (lo no capturado queda igual al estimado).
     *
     * @param  array<int, string>  $cantidadesReales  consumo_id => cantidad real
     *
     * @throws ValidationException
     */
    public function enviarAControlCalidad(OrdenProduccion $orden, string $cantidadProducida, array $cantidadesReales, User $usuario): OrdenProduccion
    {
        $producida = Decimal::normalizar($cantidadProducida);

        if (! Decimal::esPositivo($producida)) {
            throw ValidationException::withMessages(['cantidad_producida' => 'Indica las unidades producidas (si no se produjo nada, cancela la orden).']);
        }

        return DB::transaction(function () use ($orden, $producida, $cantidadesReales, $usuario): OrdenProduccion {
            $bloqueada = $this->bloquear($orden, EstadoOrdenProduccion::ControlCalidad);

            if ($bloqueada->estado !== EstadoOrdenProduccion::EnProceso) {
                throw ValidationException::withMessages(['estado' => 'Solo una orden en proceso pasa a control de calidad.']);
            }

            $this->ajustarConsumos($bloqueada, $cantidadesReales, $usuario);

            foreach ($bloqueada->consumos()->whereNull('cantidad_real')->get() as $consumo) {
                $consumo->forceFill(['cantidad_real' => $consumo->cantidad_estimada])->save();
            }

            $bloqueada->forceFill(['cantidad_producida' => $producida]);

            return $this->transicionar($orden, $bloqueada, EstadoOrdenProduccion::ControlCalidad, $usuario);
        });
    }

    /**
     * Resultado de calidad. Aprobadas > 0 → `terminada` (entrada de producto terminado); 0 → `rechazada`.
     * Las rechazadas (producidas − aprobadas) salen como merma (gasto del periodo, no capitalizable).
     *
     * @throws ValidationException
     */
    public function terminar(OrdenProduccion $orden, string $cantidadAprobada, User $usuario, ?string $motivoRechazo = null): OrdenProduccion
    {
        $aprobada = Decimal::normalizar($cantidadAprobada);

        if (Decimal::comparar($aprobada, '0') < 0) {
            throw ValidationException::withMessages(['cantidad_aprobada' => 'Las unidades aprobadas no pueden ser negativas.']);
        }

        $destino = Decimal::esPositivo($aprobada) ? EstadoOrdenProduccion::Terminada : EstadoOrdenProduccion::Rechazada;

        return DB::transaction(function () use ($orden, $aprobada, $usuario, $motivoRechazo, $destino): OrdenProduccion {
            $bloqueada = $this->bloquear($orden, $destino);

            if ($bloqueada->estado !== EstadoOrdenProduccion::ControlCalidad) {
                throw ValidationException::withMessages(['estado' => 'La orden debe estar en control de calidad.']);
            }

            $producida = $bloqueada->cantidad_producida;

            if (Decimal::comparar($aprobada, $producida) > 0) {
                throw ValidationException::withMessages(['cantidad_aprobada' => "No puedes aprobar más de las {$producida} unidades producidas."]);
            }

            $rechazada = Decimal::restar($producida, $aprobada);

            if (Decimal::esPositivo($rechazada) && ($motivoRechazo === null || trim($motivoRechazo) === '')) {
                throw ValidationException::withMessages(['motivo_rechazo' => 'Indica el motivo del rechazo.']);
            }

            $capitalizable = (int) $bloqueada->consumos()->sum('costo_total_centavos');
            $articulo = $this->articuloTerminado($bloqueada);
            $costoUnitario = Decimal::dividir((string) $capitalizable, $producida, Decimal::ESCALA_COSTO);

            $this->inventario->registrar(
                articulo: $articulo,
                almacen: $bloqueada->almacen,
                tipo: TipoMovimientoInventario::EntradaProduccion,
                cantidad: $producida,
                costoUnitario: $costoUnitario,
                origen: $bloqueada,
                motivo: "Producto terminado de la orden {$bloqueada->folio}",
                claveIdempotencia: "op:{$bloqueada->id}:entrada",
                usuario: $usuario,
            );

            $costoMerma = 0;

            if (Decimal::esPositivo($rechazada)) {
                $merma = $this->inventario->registrar(
                    articulo: $articulo,
                    almacen: $bloqueada->almacen,
                    tipo: TipoMovimientoInventario::Merma,
                    cantidad: $rechazada,
                    origen: $bloqueada,
                    motivo: "Piezas rechazadas de la orden {$bloqueada->folio}: {$motivoRechazo}",
                    claveIdempotencia: $this->siguienteClaveMerma($bloqueada),
                    usuario: $usuario,
                );
                $costoMerma = -$merma->costo_total_centavos;
            }

            $bloqueada->forceFill([
                'cantidad_aprobada' => $aprobada,
                'cantidad_rechazada' => $rechazada,
                'motivo_rechazo' => Decimal::esPositivo($rechazada) ? $motivoRechazo : null,
                'costo_merma_centavos' => $costoMerma,
                'terminada_en' => now(),
                'finalizada_en' => now(),
            ]);
            $this->guardarCostoReal($bloqueada);
            $resultado = $this->transicionar($orden, $bloqueada, $destino, $usuario, Decimal::esPositivo($rechazada) ? $motivoRechazo : null);
            $this->cerrarActividades($bloqueada, EstadoActividadEmpleado::Completada);

            if ($destino === EstadoOrdenProduccion::Terminada) {
                $this->marcarPedidoTerminado($bloqueada, $usuario);
            }

            return $resultado;
        });
    }

    /**
     * Cancela la orden. Desde borrador, planificada o en cola no hay consumos. Desde en proceso o pausada exige
     * `produccion.ordenes.cancelar_en_proceso`: cada consumo se reintegra al costo con el que salió y lo no
     * recuperable sale como merma (FINANCIAL_SCENARIOS E07-B / E21-B).
     *
     * @param  array<int, string>  $recuperable  consumo_id => cantidad que vuelve al almacén en buen estado
     *
     * @throws ValidationException
     */
    public function cancelar(OrdenProduccion $orden, string $motivo, User $usuario, array $recuperable = []): OrdenProduccion
    {
        if (trim($motivo) === '') {
            throw ValidationException::withMessages(['motivo' => 'Indica el motivo de la cancelación.']);
        }

        return DB::transaction(function () use ($orden, $motivo, $usuario, $recuperable): OrdenProduccion {
            $bloqueada = $this->bloquear($orden, EstadoOrdenProduccion::Cancelada);
            $enProceso = $bloqueada->estado->tieneConsumos();

            if ($enProceso && ! $usuario->can('produccion.ordenes.cancelar_en_proceso')) {
                throw ValidationException::withMessages(['estado' => 'Cancelar una orden en proceso requiere autorización (el material consumido se registra como merma).']);
            }

            if (! $enProceso && ! $usuario->can('produccion.ordenes.cancelar') && ! $usuario->can('produccion.ordenes.cancelar_en_proceso')) {
                throw ValidationException::withMessages(['estado' => 'No tienes autorización para cancelar órdenes de producción.']);
            }

            $costoMerma = 0;

            if ($enProceso) {
                $costoMerma = $this->reintegrarYMermar($bloqueada, $recuperable, $usuario);
            } else {
                $this->inventario->liberarReservasDeOrden($bloqueada, "Cancelación de la orden {$bloqueada->folio}: {$motivo}");
            }

            $bloqueada->forceFill([
                'motivo_cancelacion' => $motivo,
                'costo_merma_centavos' => $enProceso ? $costoMerma : null,
                'finalizada_en' => now(),
            ]);

            if ($enProceso) {
                $this->guardarCostoReal($bloqueada);
            }

            $resultado = $this->transicionar($orden, $bloqueada, EstadoOrdenProduccion::Cancelada, $usuario, $motivo);
            $this->cerrarActividades($bloqueada, EstadoActividadEmpleado::Cancelada);

            $this->auditoria->registrar(
                accion: 'cancelar',
                modulo: 'produccion',
                entidad: $bloqueada,
                valoresNuevos: ['estado' => EstadoOrdenProduccion::Cancelada->value, 'con_consumos' => $enProceso],
                descripcion: "Orden de producción {$bloqueada->folio} cancelada",
                motivo: $motivo,
                usuario: $usuario,
            );

            return $resultado;
        });
    }

    /**
     * Instantánea de costo real + varianzas (para presentar; usa la instantánea congelada).
     *
     * @return array<string, mixed>
     */
    public function resumenCostos(OrdenProduccion $orden): array
    {
        return $this->costoReal->calcular($orden);
    }

    /**
     * @param  array<int, string>  $cantidades
     */
    private function ajustarConsumos(OrdenProduccion $orden, array $cantidades, User $usuario): void
    {
        $consumos = $orden->consumos()->get()->keyBy('id');

        foreach ($cantidades as $consumoId => $valor) {
            /** @var ConsumoOrdenProduccion|null $consumo */
            $consumo = $consumos->get((int) $consumoId);

            if ($consumo === null) {
                throw ValidationException::withMessages(['consumos' => 'Un consumo no pertenece a esta orden.']);
            }

            $real = Decimal::normalizar($valor);

            if (Decimal::comparar($real, '0') < 0) {
                throw ValidationException::withMessages(["consumos.{$consumoId}" => 'El consumo real no puede ser negativo.']);
            }

            $diferencia = Decimal::restar($real, $consumo->cantidadConsumida());
            $comparacion = Decimal::comparar($diferencia, '0');

            if ($comparacion !== 0) {
                $base = "op:{$orden->id}:ajuste:{$consumo->componente_receta_id}";
                $previos = MovimientoInventario::query()
                    ->where(fn ($q) => $q->where('clave_idempotencia', $base)->orWhere('clave_idempotencia', 'like', "{$base}:%"))
                    ->count();
                $clave = $previos === 0 ? $base : "{$base}:".($previos + 1);

                if ($comparacion > 0) {
                    $this->inventario->registrarSalidaRepartida(
                        articulo: $this->articulo($consumo),
                        almacen: $orden->almacen,
                        tipo: TipoMovimientoInventario::ConsumoProduccion,
                        cantidad: $diferencia,
                        claveIdempotencia: $clave,
                        origen: $orden,
                        motivo: "Ajuste de consumo real de la orden {$orden->folio}",
                        usuario: $usuario,
                    );
                } else {
                    $this->inventario->reintegrarEnOrigen(
                        movimientos: $this->movimientosDelConsumo($orden, $consumo),
                        tipo: TipoMovimientoInventario::EntradaProduccion,
                        cantidad: Decimal::negar($diferencia),
                        claveIdempotencia: $clave,
                        costoUnitario: $this->costoUnitarioConsumido($consumo),
                        origen: $orden,
                        motivo: "Reintegro de material no consumido de la orden {$orden->folio}",
                        usuario: $usuario,
                    );
                }
            }

            $consumo->forceFill([
                'cantidad_real' => $real,
                'costo_total_centavos' => $this->costoConsumido($orden, $consumo),
            ])->save();
        }
    }

    /**
     * Reintegra cada consumo al costo con el que salió y registra como merma lo no recuperable.
     *
     * @param  array<int, string>  $recuperable
     */
    private function reintegrarYMermar(OrdenProduccion $orden, array $recuperable, User $usuario): int
    {
        $costoMerma = 0;

        foreach ($orden->consumos()->get() as $consumo) {
            $consumido = $consumo->cantidadConsumida();

            if (! Decimal::esPositivo($consumido)) {
                continue;
            }

            $recupera = Decimal::normalizar($recuperable[$consumo->id] ?? '0');

            if (Decimal::comparar($recupera, '0') < 0 || Decimal::comparar($recupera, $consumido) > 0) {
                throw ValidationException::withMessages(["recuperable.{$consumo->id}" => "Lo recuperable debe estar entre 0 y {$consumido}."]);
            }

            $articulo = $this->articulo($consumo);
            $reintegros = $this->inventario->reintegrarEnOrigen(
                movimientos: $this->movimientosDelConsumo($orden, $consumo),
                tipo: TipoMovimientoInventario::EntradaProduccion,
                cantidad: $consumido,
                claveIdempotencia: "op:{$orden->id}:reintegro:{$consumo->componente_receta_id}",
                costoUnitario: $this->costoUnitarioConsumido($consumo),
                origen: $orden,
                motivo: "Reintegro por cancelación de la orden {$orden->folio}",
                usuario: $usuario,
            );

            // Lo no recuperable sale de las mismas filas (ubicación y lote) a las que se reintegró.
            $perdido = Decimal::restar($consumido, $recupera);

            foreach ($reintegros as $reintegro) {
                if (! Decimal::esPositivo($perdido)) {
                    break;
                }

                $reintegrado = Decimal::normalizar($reintegro->cantidad);
                $porcion = Decimal::comparar($reintegrado, $perdido) < 0 ? $reintegrado : $perdido;
                $merma = $this->inventario->registrar(
                    articulo: $articulo,
                    almacen: $orden->almacen,
                    tipo: TipoMovimientoInventario::Merma,
                    cantidad: $porcion,
                    origen: $orden,
                    motivo: "Material perdido por cancelación de la orden {$orden->folio}",
                    claveIdempotencia: $this->siguienteClaveMerma($orden),
                    usuario: $usuario,
                    ubicacion: $reintegro->ubicacion,
                    lote: $reintegro->lote,
                );
                $costoMerma -= $merma->costo_total_centavos;
                $perdido = Decimal::restar($perdido, $porcion);
            }

            $consumo->forceFill(['cantidad_recuperada' => $recupera])->save();
        }

        return $costoMerma;
    }

    private function guardarCostoReal(OrdenProduccion $orden): void
    {
        $orden->setRelation('consumos', $orden->consumos()->get());
        $orden->setRelation('tiempos', $orden->tiempos()->get());
        $real = $this->costoReal->calcular($orden)['real'];

        $orden->forceFill([
            'costo_real_materiales_centavos' => $real['materiales'],
            'costo_real_insumos_centavos' => $real['insumos'],
            'costo_real_empaque_centavos' => $real['empaque'],
            'costo_real_maquina_centavos' => $real['maquina'],
            'costo_real_mano_obra_centavos' => $real['mano_obra'],
            'costo_real_indirectos_centavos' => $real['indirectos'],
            'costo_real_otros_centavos' => $real['otros'],
            'costo_real_total_centavos' => $real['total'],
        ]);
    }

    /**
     * Bloquea la OP y verifica la transición hacia `destino`.
     */
    private function bloquear(OrdenProduccion $orden, EstadoOrdenProduccion $destino): OrdenProduccion
    {
        /** @var OrdenProduccion $bloqueada */
        $bloqueada = OrdenProduccion::query()->with('almacen')->lockForUpdate()->findOrFail($orden->id);

        if ($bloqueada->estado === $destino || ! $bloqueada->estado->puedeTransicionarA($destino)) {
            throw ValidationException::withMessages([
                'estado' => "Una orden «{$bloqueada->estado->etiqueta()}» no puede pasar a «{$destino->etiqueta()}».",
            ]);
        }

        return $bloqueada;
    }

    private function transicionar(OrdenProduccion $original, OrdenProduccion $bloqueada, EstadoOrdenProduccion $destino, ?User $usuario, ?string $motivo = null): OrdenProduccion
    {
        $anterior = $bloqueada->estado;
        $bloqueada->estado = $destino;
        $bloqueada->save();

        EventoOrdenProduccion::query()->create([
            'orden_produccion_id' => $bloqueada->id,
            'estado_anterior' => $anterior,
            'estado_nuevo' => $destino,
            'motivo' => $motivo === null ? null : mb_substr($motivo, 0, 500),
            'usuario_id' => $usuario?->id,
            'ocurrio_en' => now(),
        ]);

        $original->setRawAttributes($bloqueada->getAttributes(), true);
        $original->unsetRelations();

        return $original;
    }

    /**
     * La máquina principal y las de cada operación con tiempo de máquina deben estar disponibles (§4).
     */
    private function asegurarMaquinasDisponibles(OrdenProduccion $orden): void
    {
        $ids = collect($this->operacionesCongeladas($orden))
            ->filter(fn (array $op): bool => $op['maquina_id'] !== null && Decimal::esPositivo((string) $op['horas_maquina']))
            ->pluck('maquina_id')
            ->push($orden->maquina_id)
            ->filter()
            ->unique()
            ->all();

        foreach (Maquina::query()->whereKey($ids)->lockForUpdate()->get() as $maquina) {
            if (! $maquina->estaDisponible()) {
                throw ValidationException::withMessages(['maquina_id' => "La máquina {$maquina->codigo} está «{$maquina->estado->etiqueta()}»: no se puede iniciar la producción."]);
            }
        }
    }

    /**
     * Operaciones de la instantánea congelada al planificar (vacío si aún no se planifica).
     *
     * @return list<array<string, mixed>>
     */
    private function operacionesCongeladas(OrdenProduccion $orden): array
    {
        $operaciones = $orden->instantanea_costo_estandar['operaciones'] ?? [];

        return is_array($operaciones) ? array_values(array_filter($operaciones, 'is_array')) : [];
    }

    private function requiereMaquina(OrdenProduccion $orden): bool
    {
        return collect($this->operacionesCongeladas($orden))
            ->contains(fn (array $op): bool => Decimal::esPositivo((string) $op['horas_maquina']));
    }

    /**
     * − Σ costo de los movimientos de consumo y ajuste de un componente (lo que salió a producción en proceso).
     */
    private function costoConsumido(OrdenProduccion $orden, ConsumoOrdenProduccion $consumo): int
    {
        return -(int) $this->consultaMovimientosDelConsumo($orden, $consumo)->sum('costo_total_centavos');
    }

    /**
     * Movimientos del consumo de un componente: el consumo inicial y sus piezas (`op:{id}:consumo:{c}[:p{n}]`) y los
     * ajustes (`op:{id}:ajuste:{c}[:n][:p{n}]`), con su ubicación y lote.
     *
     * @return list<MovimientoInventario>
     */
    private function movimientosDelConsumo(OrdenProduccion $orden, ConsumoOrdenProduccion $consumo): array
    {
        return array_values($this->consultaMovimientosDelConsumo($orden, $consumo)->orderBy('id')->get()->all());
    }

    /**
     * @return Builder<MovimientoInventario>
     */
    private function consultaMovimientosDelConsumo(OrdenProduccion $orden, ConsumoOrdenProduccion $consumo): Builder
    {
        $consumoBase = "op:{$orden->id}:consumo:{$consumo->componente_receta_id}";
        $ajusteBase = "op:{$orden->id}:ajuste:{$consumo->componente_receta_id}";

        return MovimientoInventario::query()
            ->where(fn ($q) => $q
                ->where('clave_idempotencia', $consumoBase)
                ->orWhere('clave_idempotencia', 'like', "{$consumoBase}:p%")
                ->orWhere('clave_idempotencia', $ajusteBase)
                ->orWhere('clave_idempotencia', 'like', "{$ajusteBase}:%"));
    }

    /**
     * Aparta el material de todos los consumos; si alguno no alcanza, informa todos los faltantes y no aparta nada.
     *
     * @throws ValidationException
     */
    private function apartarMaterial(OrdenProduccion $orden): void
    {
        $faltantes = [];

        foreach ($orden->consumos()->with(['articulo.material', 'articulo.variante.producto'])->orderBy('id')->get() as $consumo) {
            if (! Decimal::esPositivo($consumo->cantidad_estimada)) {
                continue;
            }

            try {
                $this->inventario->reservarParaOrden($orden, $consumo->articulo, $consumo->cantidad_estimada);
            } catch (ValidationException) {
                $disponible = $this->inventario->disponibleParaReserva($consumo->articulo, $orden->almacen);
                $faltantes[] = "«{$consumo->articulo->nombreVisible()}»: se requieren {$consumo->cantidad_estimada} y hay {$disponible} disponibles (sin lo apartado para pedidos y otras órdenes).";
            }
        }

        if ($faltantes !== []) {
            throw ValidationException::withMessages(['consumos' => 'Material insuficiente en el almacén: '.implode(' ', $faltantes)]);
        }
    }

    /**
     * Costo unitario promedio con el que salió el material de un consumo (para reintegrarlo sin revaluar).
     */
    private function costoUnitarioConsumido(ConsumoOrdenProduccion $consumo): string
    {
        $consumido = $consumo->cantidadConsumida();

        if (Decimal::esPositivo($consumido) && $consumo->costo_total_centavos > 0) {
            return Decimal::dividir((string) $consumo->costo_total_centavos, $consumido, Decimal::ESCALA_COSTO);
        }

        return Decimal::normalizar($consumo->costo_unitario_centavos ?? '0', Decimal::ESCALA_COSTO);
    }

    private function siguienteClaveMerma(OrdenProduccion $orden): string
    {
        $previas = MovimientoInventario::query()->where('clave_idempotencia', 'like', "op:{$orden->id}:merma:%")->count();

        return "op:{$orden->id}:merma:".($previas + 1);
    }

    private function articulo(ConsumoOrdenProduccion $consumo): ArticuloInventario
    {
        return ArticuloInventario::query()->findOrFail($consumo->articulo_inventario_id);
    }

    private function articuloTerminado(OrdenProduccion $orden): ArticuloInventario
    {
        $articuloId = $orden->variante->articulo_inventario_id;

        if ($articuloId === null) {
            throw ValidationException::withMessages(['variante' => 'La variante no controla inventario.']);
        }

        return ArticuloInventario::query()->findOrFail($articuloId);
    }

    private function cerrarActividades(OrdenProduccion $orden, EstadoActividadEmpleado $estado): void
    {
        $orden->actividades()
            ->whereIn('estado', [EstadoActividadEmpleado::Pendiente->value, EstadoActividadEmpleado::EnProceso->value])
            ->get()
            ->each(fn (ActividadEmpleado $actividad) => $actividad->forceFill([
                'estado' => $estado,
                'completada_en' => $estado === EstadoActividadEmpleado::Completada ? now() : null,
            ])->save());
    }

    private function marcarPedidoEnFabricacion(OrdenProduccion $orden, User $usuario): void
    {
        $pedido = $orden->pedido_id === null ? null : Pedido::query()->find($orden->pedido_id);

        if ($pedido !== null && $pedido->estado === EstadoPedido::Confirmado && $pedido->estado_fabricacion === EstadoFabricacionPedido::Pendiente) {
            $this->pedidos->cambiarFabricacion($pedido, EstadoFabricacionPedido::EnProceso, $usuario);
        }
    }

    /**
     * El pedido queda con fabricación terminada cuando toda línea fabricable tiene aprobado ≥ su cantidad.
     */
    private function marcarPedidoTerminado(OrdenProduccion $orden, User $usuario): void
    {
        $pedido = $orden->pedido_id === null ? null : Pedido::query()->find($orden->pedido_id);

        if ($pedido === null || $pedido->estado !== EstadoPedido::Confirmado || $pedido->estado_fabricacion !== EstadoFabricacionPedido::EnProceso) {
            return;
        }

        $lineas = LineaPedido::query()
            ->where('pedido_id', $pedido->id)
            ->whereHas('variante.producto', fn ($q) => $q->whereIn('tipo', [TipoProducto::BajoPedido->value, TipoProducto::Personalizable->value]))
            ->get();

        foreach ($lineas as $linea) {
            $aprobado = '0';

            foreach (OrdenProduccion::query()->where('linea_pedido_id', $linea->id)->where('estado', EstadoOrdenProduccion::Terminada->value)->pluck('cantidad_aprobada') as $cantidad) {
                $aprobado = Decimal::sumar($aprobado, Decimal::normalizar((string) $cantidad));
            }

            if (Decimal::comparar($aprobado, Decimal::normalizar($linea->cantidad)) < 0) {
                return;
            }
        }

        $this->pedidos->cambiarFabricacion($pedido, EstadoFabricacionPedido::Terminada, $usuario);
    }

    /**
     * Cantidades físicas a escala 4 con redondeo half-up (la instantánea viene a escala 8).
     */
    private function redondearCantidad(string $valor): string
    {
        return Decimal::normalizar(Decimal::sumar($valor, str_starts_with($valor, '-') ? '-0.00005' : '0.00005', 8));
    }
}
