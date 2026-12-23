<?php

namespace App\Actions\Posventa;

use App\Actions\Comercial\CrearNotaCredito;
use App\Actions\Finanzas\RegistrarReembolso;
use App\Enums\ConceptoLinea;
use App\Enums\CondicionDevolucion;
use App\Enums\DireccionPago;
use App\Enums\EstadoAplicacion;
use App\Enums\EstadoDevolucion;
use App\Enums\EstadoPago;
use App\Enums\MotivoDevolucion;
use App\Enums\MotivoNotaCredito;
use App\Enums\MotivoReembolso;
use App\Enums\OrigenPosventa;
use App\Enums\ResolucionDevolucion;
use App\Enums\TipoPago;
use App\Enums\TipoProducto;
use App\Models\AplicacionPago;
use App\Models\Devolucion;
use App\Models\DocumentoSaldo;
use App\Models\LineaDevolucion;
use App\Models\LineaNotaCredito;
use App\Models\LineaVenta;
use App\Models\Pago;
use App\Models\PoliticaPosventa;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Models\Venta;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Folios\GeneradorFolios;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo de vida de las devoluciones (solicitada → aprobada | rechazada → recibida → resuelta; cancelable antes de
 * recibir). La resolución usa las Actions financieras existentes sin modificarlas:
 *
 * - Nota de crédito: `CrearNotaCredito` con motivo `devolucion` por lo **recibido**; ella misma reingresa al
 *   inventario (`devolucion_cliente`) y registra la merma de lo no revendible. Su documento negativo es el saldo a
 *   favor del cliente.
 * - Reembolso: la nota anterior + `RegistrarReembolso` al cobro original por el total de la nota (§5.3: después de
 *   reconocer la venta, todo reembolso exige nota de crédito previa por el mismo importe).
 * - Reposición: reingreso de lo recibido y salida de la pieza de reemplazo con `MovimientosInventarioPosventa`.
 *
 * Reglas de solicitud: solo ventas con cliente, líneas de producto, cantidades no comprometidas por notas de crédito
 * ni por otras devoluciones activas, dentro de la ventana configurada (`politicas_posventa`) y con la regla de
 * personalizados. Sin política configurada el portal no acepta solicitudes; el ERP sí puede capturarlas.
 *
 * Toda operación es idempotente (clave o estado) y queda en la línea de tiempo y en la auditoría.
 *
 * @phpstan-type LineaSolicitud array{linea_venta_id: int, cantidad: string}
 * @phpstan-type LineaInspeccion array{linea_devolucion_id: int, cantidad_recibida: string, condicion: CondicionDevolucion, notas?: string|null}
 */
class GestionarDevoluciones
{
    public function __construct(
        private readonly CrearNotaCredito $notas,
        private readonly RegistrarReembolso $reembolsos,
        private readonly MovimientosInventarioPosventa $inventario,
        private readonly RegistrarEventoPosventa $eventos,
        private readonly GeneradorFolios $folios,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @param  list<LineaSolicitud>  $lineas
     *
     * @throws ValidationException
     */
    public function solicitar(
        Venta $venta,
        OrigenPosventa $origen,
        MotivoDevolucion $motivo,
        string $descripcion,
        array $lineas,
        User $usuario,
        string $claveIdempotencia,
        ?ResolucionDevolucion $resolucionSolicitada = null,
    ): Devolucion {
        $clave = "devolucion:{$claveIdempotencia}";

        if (($existente = Devolucion::query()->where('clave_idempotencia', $clave)->first()) !== null) {
            return $existente;
        }

        if ($venta->cliente_id === null) {
            throw ValidationException::withMessages(['venta' => 'La venta no tiene cliente: registra primero al cliente para tramitar la devolución.']);
        }

        if ($lineas === []) {
            throw ValidationException::withMessages(['lineas' => 'Indica al menos un producto a devolver.']);
        }

        $politica = PoliticaPosventa::vigente();
        $this->validarVentana($venta, $politica, $origen);

        return DB::transaction(function () use ($venta, $origen, $motivo, $descripcion, $lineas, $usuario, $clave, $resolucionSolicitada, $politica): Devolucion {
            /** @var Venta $venta */
            $venta = Venta::query()->whereKey($venta->id)->lockForUpdate()->firstOrFail();
            $validadas = [];

            foreach ($lineas as $indice => $entrada) {
                $validadas[] = $this->validarLinea($venta, $entrada, $indice, $motivo, $politica, $origen);
            }

            $devolucion = Devolucion::query()->forceCreate([
                'folio' => $this->folios->siguiente('devolucion'),
                'venta_id' => $venta->id,
                'cliente_id' => $venta->cliente_id,
                'origen' => $origen,
                'estado' => EstadoDevolucion::Solicitada,
                'motivo' => $motivo,
                'descripcion' => mb_substr($descripcion, 0, 1000),
                'resolucion_solicitada' => $resolucionSolicitada,
                'solicitada_por' => $usuario->id,
                'clave_idempotencia' => $clave,
            ]);

            foreach ($validadas as [$lineaVenta, $cantidad, $personalizado]) {
                LineaDevolucion::query()->forceCreate([
                    'devolucion_id' => $devolucion->id,
                    'linea_venta_id' => $lineaVenta->id,
                    'cantidad' => $cantidad,
                    'es_personalizado' => $personalizado,
                ]);
            }

            $this->eventos->ejecutar($devolucion, 'solicitud', "Devolución {$devolucion->folio} solicitada desde {$origen->etiqueta()}", $usuario, null, EstadoDevolucion::Solicitada->value);
            $this->auditoria->registrar('solicitar_devolucion', 'posventa', $devolucion, [], ['folio' => $devolucion->folio, 'venta' => $venta->folio, 'origen' => $origen->value, 'motivo' => $motivo->value], "Devolución {$devolucion->folio}", usuario: $usuario);

            return $devolucion;
        });
    }

    /**
     * @throws ValidationException
     */
    public function aprobar(Devolucion $devolucion, User $usuario, ?string $notas = null): Devolucion
    {
        return $this->transicion($devolucion, EstadoDevolucion::Aprobada, $usuario, 'Devolución aprobada', function (Devolucion $d) use ($usuario, $notas): void {
            $d->forceFill(['aprobada_por' => $usuario->id, 'aprobada_en' => CarbonImmutable::now(), 'notas_internas' => $notas ?? $d->notas_internas]);
        });
    }

    /**
     * @throws ValidationException
     */
    public function rechazar(Devolucion $devolucion, string $motivo, User $usuario): Devolucion
    {
        return $this->transicion($devolucion, EstadoDevolucion::Rechazada, $usuario, "Devolución rechazada: {$motivo}", function (Devolucion $d) use ($usuario, $motivo): void {
            $d->forceFill(['rechazada_por' => $usuario->id, 'rechazada_en' => CarbonImmutable::now(), 'motivo_rechazo' => mb_substr($motivo, 0, 500)]);
        }, $motivo);
    }

    /**
     * @throws ValidationException
     */
    public function cancelar(Devolucion $devolucion, string $motivo, User $usuario): Devolucion
    {
        return $this->transicion($devolucion, EstadoDevolucion::Cancelada, $usuario, "Devolución cancelada: {$motivo}", function (Devolucion $d) use ($usuario, $motivo): void {
            $d->forceFill(['cancelada_por' => $usuario->id, 'cancelada_en' => CarbonImmutable::now(), 'motivo_cancelacion' => mb_substr($motivo, 0, 500)]);
        }, $motivo);
    }

    /**
     * Registra la recepción y la inspección de cada línea (cantidad recibida y condición).
     *
     * @param  list<LineaInspeccion>  $inspeccion
     *
     * @throws ValidationException
     */
    public function recibir(Devolucion $devolucion, array $inspeccion, User $usuario): Devolucion
    {
        return $this->transicion($devolucion, EstadoDevolucion::Recibida, $usuario, 'Mercancía recibida e inspeccionada', function (Devolucion $d) use ($inspeccion, $usuario): void {
            $porId = collect($inspeccion)->keyBy('linea_devolucion_id');
            $lineas = $d->lineas()->get();

            if ($lineas->count() !== $porId->count() || $lineas->pluck('id')->diff($porId->keys())->isNotEmpty()) {
                throw ValidationException::withMessages(['lineas' => 'Inspecciona cada línea de la devolución.']);
            }

            foreach ($lineas as $indice => $linea) {
                /** @var LineaInspeccion $datos */
                $datos = $porId->get($linea->id);
                $recibida = Decimal::normalizar($datos['cantidad_recibida']);

                if (! Decimal::esPositivo($recibida) || Decimal::comparar($recibida, Decimal::normalizar($linea->cantidad)) > 0) {
                    throw ValidationException::withMessages(["lineas.{$indice}.cantidad_recibida" => 'La cantidad recibida debe ser mayor que cero y no exceder la solicitada.']);
                }

                $linea->forceFill([
                    'cantidad_recibida' => $recibida,
                    'condicion' => $datos['condicion'],
                    'notas_inspeccion' => isset($datos['notas']) ? mb_substr((string) $datos['notas'], 0, 500) : null,
                ])->save();
            }

            $d->forceFill(['recibida_por' => $usuario->id, 'recibida_en' => CarbonImmutable::now()]);
        });
    }

    /**
     * Resuelve una devolución recibida. Exige, además del permiso de posventa que verifica la policy, el permiso
     * financiero de lo que se ejecuta: `comercial.notas_credito.crear` y, para reembolsar,
     * `finanzas.reembolsos.autorizar`.
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function resolver(Devolucion $devolucion, ResolucionDevolucion $resolucion, User $usuario, ?Pago $pagoOrigen = null, ?string $notas = null): Devolucion
    {
        if ($devolucion->estado === EstadoDevolucion::Resuelta) {
            return $devolucion;
        }

        if ($resolucion !== ResolucionDevolucion::Reposicion && ! $usuario->can('comercial.notas_credito.crear')) {
            throw new AuthorizationException('Resolver con nota de crédito requiere el permiso para emitir notas de crédito.');
        }

        if ($resolucion === ResolucionDevolucion::Reembolso && ! $usuario->can('finanzas.reembolsos.autorizar')) {
            throw new AuthorizationException('Resolver con reembolso requiere el permiso para autorizar reembolsos.');
        }

        return DB::transaction(function () use ($devolucion, $resolucion, $usuario, $pagoOrigen, $notas): Devolucion {
            /** @var Devolucion $devolucion */
            $devolucion = Devolucion::query()->whereKey($devolucion->id)->lockForUpdate()->firstOrFail();

            if ($devolucion->estado === EstadoDevolucion::Resuelta) {
                return $devolucion;
            }

            $anterior = $devolucion->estado;
            $anterior->asegurarTransicionA(EstadoDevolucion::Resuelta);
            $venta = $devolucion->venta()->firstOrFail();
            $lineas = $devolucion->lineas()->with('lineaVenta')->get();
            $cambios = ['resolucion' => $resolucion, 'resuelta_por' => $usuario->id, 'resuelta_en' => CarbonImmutable::now()];
            $descripcion = "Devolución {$devolucion->folio}: {$devolucion->motivo->etiqueta()}";

            if ($resolucion === ResolucionDevolucion::Reposicion) {
                foreach ($lineas as $linea) {
                    $clave = "devolucion:{$devolucion->id}:linea:{$linea->id}";
                    $cantidad = Decimal::normalizar((string) $linea->cantidad_recibida);
                    $this->inventario->reingresar($linea->lineaVenta, $cantidad, $linea->condicion ?? CondicionDevolucion::Merma, $devolucion, $clave, $usuario, $devolucion->folio);
                    $movimiento = $this->inventario->reponer($linea->lineaVenta, $cantidad, $devolucion, $clave, $usuario, $devolucion->folio);
                    $linea->forceFill(['movimiento_reposicion_id' => $movimiento?->id])->save();
                }
            } else {
                $nota = $this->notas->ejecutar(
                    $venta,
                    MotivoNotaCredito::Devolucion,
                    array_values($lineas->map(fn (LineaDevolucion $l): array => [
                        'linea_venta_id' => $l->linea_venta_id,
                        'cantidad' => Decimal::normalizar((string) $l->cantidad_recibida),
                        'revendible' => $l->condicion === CondicionDevolucion::Revendible,
                    ])->all()),
                    $usuario,
                    "devolucion:{$devolucion->id}",
                    $descripcion,
                );
                $cambios['nota_credito_id'] = $nota->id;

                if ($resolucion === ResolucionDevolucion::Reembolso) {
                    if ($pagoOrigen === null || ! $this->cobrosReembolsables($venta)->contains('id', $pagoOrigen->id)) {
                        throw ValidationException::withMessages(['pago_id' => 'Selecciona un cobro de esta venta para reembolsar.']);
                    }

                    $reembolso = $this->reembolsos->ejecutar(
                        $pagoOrigen, $nota->total_centavos, MotivoReembolso::Devolucion, $usuario,
                        "devolucion:{$devolucion->id}:reembolso", notaCredito: $nota, descripcion: $descripcion,
                    );
                    $cambios['reembolso_id'] = $reembolso->id;
                }
            }

            if ($notas !== null && $notas !== '') {
                $cambios['notas_internas'] = mb_substr($notas, 0, 1000);
            }

            $devolucion->forceFill(['estado' => EstadoDevolucion::Resuelta, ...$cambios])->save();
            $this->eventos->ejecutar($devolucion, 'resolucion', "Resuelta: {$resolucion->etiqueta()}", $usuario, $anterior->value, EstadoDevolucion::Resuelta->value, datos: array_filter(['nota_credito_id' => $cambios['nota_credito_id'] ?? null, 'reembolso_id' => $cambios['reembolso_id'] ?? null]));
            $this->auditoria->registrar('resolver_devolucion', 'posventa', $devolucion, ['estado' => $anterior->value], ['estado' => 'resuelta', 'resolucion' => $resolucion->value, 'nota_credito_id' => $cambios['nota_credito_id'] ?? null, 'reembolso_id' => $cambios['reembolso_id'] ?? null], "Devolución {$devolucion->folio} resuelta", $notas, usuario: $usuario);

            return $devolucion;
        });
    }

    /**
     * Cobros de la venta que pueden reembolsarse: los del pedido y los aplicados a su documento por cobrar.
     *
     * @return Collection<int, Pago>
     */
    public function cobrosReembolsables(Venta $venta): Collection
    {
        $documento = DocumentoSaldo::query()->where('origen_type', $venta->getMorphClass())->where('origen_id', $venta->id)->first();
        $aplicados = $documento === null ? [] : AplicacionPago::query()
            ->where('documento_saldo_id', $documento->id)
            ->where('estado', EstadoAplicacion::Activa)
            ->pluck('pago_id')
            ->all();

        return Pago::query()
            ->where('tipo', TipoPago::CobroCliente)
            ->where('direccion', DireccionPago::Entrada)
            ->where('estado', EstadoPago::Registrado)
            ->where(fn ($q) => $q->whereIn('id', $aplicados)->when($venta->pedido_id !== null, fn ($q) => $q->orWhere('pedido_id', $venta->pedido_id)))
            ->orderBy('fecha_pago')
            ->get();
    }

    /**
     * Cantidad de una línea de venta que aún puede devolverse: lo vendido menos lo ya acreditado en notas de crédito
     * y lo comprometido por devoluciones activas.
     */
    public function cantidadDisponible(LineaVenta $linea): string
    {
        $acreditada = LineaNotaCredito::query()->where('linea_venta_id', $linea->id)->get()
            ->reduce(fn (string $suma, LineaNotaCredito $l): string => Decimal::sumar($suma, Decimal::normalizar($l->cantidad)), '0');
        $comprometida = LineaDevolucion::query()
            ->where('linea_venta_id', $linea->id)
            ->whereHas('devolucion', fn ($q) => $q->whereIn('estado', EstadoDevolucion::activos()))
            ->get()
            ->reduce(fn (string $suma, LineaDevolucion $l): string => Decimal::sumar($suma, Decimal::normalizar($l->cantidad)), '0');

        $disponible = Decimal::restar(Decimal::restar(Decimal::normalizar($linea->cantidad), $acreditada), $comprometida);

        return Decimal::esPositivo($disponible) ? $disponible : '0.0000';
    }

    /**
     * Fin de la ventana de devolución de una venta según la política; null si no está configurada.
     */
    public static function finVentana(Venta $venta, ?PoliticaPosventa $politica = null): ?CarbonImmutable
    {
        $dias = ($politica ?? PoliticaPosventa::vigente())->dias_ventana_devolucion;

        return $dias === null ? null : CarbonImmutable::instance($venta->reconocida_en)->addDays($dias);
    }

    public static function esPersonalizado(LineaVenta $linea): bool
    {
        $linea->loadMissing('lineaPedido');

        if ($linea->lineaPedido?->personalizacion !== null && $linea->lineaPedido->personalizacion !== []) {
            return true;
        }

        if ($linea->variante_producto_id === null) {
            return false;
        }

        $variante = VarianteProducto::query()->withTrashed()->with(['producto' => fn ($q) => $q->withTrashed()])->find($linea->variante_producto_id);

        return $variante?->producto?->tipo === TipoProducto::Personalizable;
    }

    /**
     * @throws ValidationException
     */
    private function validarVentana(Venta $venta, PoliticaPosventa $politica, OrigenPosventa $origen): void
    {
        $fin = self::finVentana($venta, $politica);

        if ($fin === null) {
            if ($origen === OrigenPosventa::Portal) {
                throw ValidationException::withMessages(['venta' => 'Las devoluciones en línea aún no están disponibles: la política de devoluciones está pendiente de configurar. Contáctanos para tramitarla.']);
            }

            return;
        }

        if (CarbonImmutable::now()->greaterThan($fin)) {
            throw ValidationException::withMessages(['venta' => 'La venta está fuera de la ventana de devolución ('.$politica->dias_ventana_devolucion.' días desde la entrega).']);
        }
    }

    /**
     * @param  LineaSolicitud  $entrada
     * @return array{0: LineaVenta, 1: string, 2: bool}
     *
     * @throws ValidationException
     */
    private function validarLinea(Venta $venta, array $entrada, int $indice, MotivoDevolucion $motivo, PoliticaPosventa $politica, OrigenPosventa $origen): array
    {
        $campo = "lineas.{$indice}";
        /** @var LineaVenta|null $linea */
        $linea = $venta->lineas()->whereKey($entrada['linea_venta_id'])->first();

        if ($linea === null) {
            throw ValidationException::withMessages(["{$campo}.linea_venta_id" => 'La línea no pertenece a la venta.']);
        }

        if ($linea->concepto !== ConceptoLinea::Producto) {
            throw ValidationException::withMessages(["{$campo}.linea_venta_id" => "«{$linea->descripcion}» no es un producto devolvible."]);
        }

        $cantidad = Decimal::normalizar($entrada['cantidad']);
        $disponible = $this->cantidadDisponible($linea);

        if (! Decimal::esPositivo($cantidad) || Decimal::comparar($cantidad, $disponible) > 0) {
            throw ValidationException::withMessages(["{$campo}.cantidad" => "La cantidad debe ser mayor que cero y no exceder {$disponible} de «{$linea->descripcion}»."]);
        }

        $personalizado = self::esPersonalizado($linea);

        if ($personalizado) {
            $regla = $politica->regla_personalizados;

            if ($regla === null && $origen === OrigenPosventa::Portal) {
                throw ValidationException::withMessages(["{$campo}.linea_venta_id" => "«{$linea->descripcion}» es personalizado y la regla de devolución de personalizados está pendiente de configurar. Contáctanos."]);
            }

            if ($regla !== null && ! $regla->permite($motivo)) {
                throw ValidationException::withMessages(["{$campo}.linea_venta_id" => "«{$linea->descripcion}» es personalizado: {$regla->etiqueta()}."]);
            }
        }

        return [$linea, $cantidad, $personalizado];
    }

    /**
     * @param  \Closure(Devolucion): void  $aplicar
     *
     * @throws ValidationException
     */
    private function transicion(Devolucion $devolucion, EstadoDevolucion $destino, User $usuario, string $descripcion, \Closure $aplicar, ?string $motivo = null): Devolucion
    {
        return DB::transaction(function () use ($devolucion, $destino, $usuario, $descripcion, $aplicar, $motivo): Devolucion {
            /** @var Devolucion $devolucion */
            $devolucion = Devolucion::query()->whereKey($devolucion->id)->lockForUpdate()->firstOrFail();
            $anterior = $devolucion->estado;

            if ($anterior === $destino) {
                return $devolucion;
            }

            $anterior->asegurarTransicionA($destino);
            $aplicar($devolucion);
            $devolucion->forceFill(['estado' => $destino])->save();

            $this->eventos->ejecutar($devolucion, 'estado', $descripcion, $usuario, $anterior->value, $destino->value);
            $this->auditoria->registrar("devolucion_{$destino->value}", 'posventa', $devolucion, ['estado' => $anterior->value], ['estado' => $destino->value], "Devolución {$devolucion->folio}: {$destino->etiqueta()}", $motivo, usuario: $usuario);

            return $devolucion;
        });
    }
}
