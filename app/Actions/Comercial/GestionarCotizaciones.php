<?php

namespace App\Actions\Comercial;

use App\Actions\Posventa\RegistrarEventoPosventa;
use App\Enums\CanalPedido;
use App\Enums\EstadoCotizacion;
use App\Models\Cliente;
use App\Models\Cotizacion;
use App\Models\Impuesto;
use App\Models\LineaCotizacion;
use App\Models\PoliticaPosventa;
use App\Models\Receta;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Notifications\CotizacionEnviada;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Costeo\CalculadoraCostoEstandar;
use App\Services\Folios\GeneradorFolios;
use App\Support\Decimal;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cotizaciones a clientes por versiones.
 *
 * - Importes con `CalcularImportesPedido` (mismas reglas que pedidos: BCMath, half-up por línea, prorrateo del
 *   descuento global por residuo mayor). Descuentos solo con `comercial.cotizaciones.autorizar_descuentos`.
 * - Costo estándar por línea: versión activa de la receta de la variante (o del producto) con
 *   `CalculadoraCostoEstandar`; si no hay receta, el costo estimado de la variante. Es una instantánea interna.
 * - Solo el borrador se edita. Enviar fija la versión, reemplaza la versión enviada anterior del mismo folio y manda
 *   por correo un enlace firmado que vence al terminar la vigencia (zona comercial).
 * - El cliente acepta o rechaza (portal o enlace firmado) con registro de fecha, IP y agente.
 * - Convertir crea y confirma un pedido con `GestionarPedidos` (canal `cotizacion`) una sola vez (`pedido_id` único y
 *   bloqueo de fila). Si los precios del catálogo cambiaron y el total ya no coincide, se rechaza: hay que emitir una
 *   nueva versión. Con descuentos, `GestionarPedidos` exige además `comercial.pedidos.autorizar_descuentos`.
 *
 * @phpstan-import-type LineaEntrada from CalcularImportesPedido
 * @phpstan-import-type ResultadoImportes from CalcularImportesPedido
 *
 * @phpstan-type DatosCotizacion array{titulo: string, descripcion?: string|null, condiciones?: string|null, notas_internas?: string|null, vigente_hasta?: string|null}
 */
class GestionarCotizaciones
{
    public function __construct(
        private readonly CalcularImportesPedido $calcular,
        private readonly GestionarPedidos $pedidos,
        private readonly CalculadoraCostoEstandar $costeo,
        private readonly RegistrarEventoPosventa $eventos,
        private readonly GeneradorFolios $folios,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @param  DatosCotizacion  $datos
     * @param  list<LineaEntrada>  $lineas
     *
     * @throws ValidationException
     */
    public function crear(Cliente $cliente, array $datos, array $lineas, int $descuentoGlobalCentavos, User $usuario): Cotizacion
    {
        $importes = $this->calcular->ejecutar($lineas, $descuentoGlobalCentavos);
        $conDescuento = $this->asegurarAutorizacionDescuentos($importes, $usuario);
        $politica = PoliticaPosventa::vigente();

        return DB::transaction(function () use ($cliente, $datos, $lineas, $importes, $conDescuento, $usuario, $politica): Cotizacion {
            $cotizacion = Cotizacion::query()->forceCreate([
                'uuid' => (string) Str::uuid(),
                'folio' => $this->folios->siguiente('cotizacion'),
                'version' => 1,
                'cliente_id' => $cliente->id,
                'estado' => EstadoCotizacion::Borrador,
                ...$this->encabezado($datos, $politica),
                ...$this->totales($importes),
                'descuento_autorizado_por' => $conDescuento ? $usuario->id : null,
                'creado_por' => $usuario->id,
            ]);

            $this->guardarLineas($cotizacion, $importes, $lineas);
            $this->eventos->ejecutar($cotizacion, 'creada', "Cotización {$cotizacion->folioVersion()} creada", $usuario, null, EstadoCotizacion::Borrador->value, visibleCliente: false);
            $this->auditoria->registrar('crear_cotizacion', 'comercial', $cotizacion, [], ['folio' => $cotizacion->folioVersion(), 'total_centavos' => $cotizacion->total_centavos], "Cotización {$cotizacion->folioVersion()}", usuario: $usuario);

            return $cotizacion;
        });
    }

    /**
     * @param  DatosCotizacion  $datos
     * @param  list<LineaEntrada>  $lineas
     *
     * @throws ValidationException
     */
    public function actualizar(Cotizacion $cotizacion, Cliente $cliente, array $datos, array $lineas, int $descuentoGlobalCentavos, User $usuario): Cotizacion
    {
        $importes = $this->calcular->ejecutar($lineas, $descuentoGlobalCentavos);
        $conDescuento = $this->asegurarAutorizacionDescuentos($importes, $usuario);
        $politica = PoliticaPosventa::vigente();

        return DB::transaction(function () use ($cotizacion, $cliente, $datos, $lineas, $importes, $conDescuento, $usuario, $politica): Cotizacion {
            $cotizacion = $this->bloquear($cotizacion);

            if ($cotizacion->estado !== EstadoCotizacion::Borrador) {
                throw ValidationException::withMessages(['estado' => 'Una cotización enviada no se edita: crea una nueva versión.']);
            }

            $cotizacion->lineas()->delete();
            $cotizacion->forceFill([
                'cliente_id' => $cliente->id,
                ...$this->encabezado($datos, $politica),
                ...$this->totales($importes),
                'descuento_autorizado_por' => $conDescuento ? $usuario->id : null,
            ])->save();

            $this->guardarLineas($cotizacion, $importes, $lineas);
            $this->eventos->ejecutar($cotizacion, 'editada', 'Borrador editado', $usuario, visibleCliente: false);

            return $cotizacion;
        });
    }

    /**
     * Envía la versión por correo y la fija. Devuelve el enlace firmado enviado.
     *
     * @throws ValidationException
     */
    public function enviar(Cotizacion $cotizacion, User $usuario, ?string $correo = null): string
    {
        return DB::transaction(function () use ($cotizacion, $usuario, $correo): string {
            $cotizacion = $this->bloquear($cotizacion);
            $cotizacion->estado->asegurarTransicionA(EstadoCotizacion::Enviada);

            if ($cotizacion->estado === EstadoCotizacion::Enviada) {
                return $this->enlacePublico($cotizacion);
            }

            if ($cotizacion->lineas()->doesntExist()) {
                throw ValidationException::withMessages(['lineas' => 'La cotización no tiene líneas.']);
            }

            if ($cotizacion->estaVencida()) {
                throw ValidationException::withMessages(['vigente_hasta' => 'La vigencia ya terminó: actualízala antes de enviar.']);
            }

            $destino = $correo ?? $cotizacion->cliente->correo;

            if ($destino === null || $destino === '') {
                throw ValidationException::withMessages(['correo' => 'El cliente no tiene correo: indícalo para enviar la cotización.']);
            }

            Cotizacion::query()
                ->where('folio', $cotizacion->folio)
                ->whereKeyNot($cotizacion->id)
                ->where('estado', EstadoCotizacion::Enviada)
                ->get()
                ->each(function (Cotizacion $previa) use ($usuario, $cotizacion): void {
                    $previa->forceFill(['estado' => EstadoCotizacion::Reemplazada])->save();
                    $this->eventos->ejecutar($previa, 'estado', "Reemplazada por la versión {$cotizacion->version}", $usuario, EstadoCotizacion::Enviada->value, EstadoCotizacion::Reemplazada->value);
                });

            $cotizacion->forceFill([
                'estado' => EstadoCotizacion::Enviada,
                'enviada_por' => $usuario->id,
                'enviada_en' => CarbonImmutable::now(),
                'correo_envio' => $destino,
            ])->save();

            $enlace = $this->enlacePublico($cotizacion);
            Notification::route('mail', $destino)->notify(new CotizacionEnviada($cotizacion, $enlace));

            $this->eventos->ejecutar($cotizacion, 'estado', 'Cotización enviada por correo', $usuario, EstadoCotizacion::Borrador->value, EstadoCotizacion::Enviada->value);
            $this->auditoria->registrar('enviar_cotizacion', 'comercial', $cotizacion, ['estado' => 'borrador'], ['estado' => 'enviada'], "Cotización {$cotizacion->folioVersion()} enviada", usuario: $usuario);

            return $enlace;
        });
    }

    /**
     * Copia una versión fijada (enviada, rechazada, reemplazada o vencida) a un nuevo borrador del mismo folio.
     *
     * @throws ValidationException
     */
    public function nuevaVersion(Cotizacion $origen, User $usuario): Cotizacion
    {
        return DB::transaction(function () use ($origen, $usuario): Cotizacion {
            $origen = $this->bloquear($origen);

            if (! in_array($origen->estado, [EstadoCotizacion::Enviada, EstadoCotizacion::Rechazada, EstadoCotizacion::Reemplazada], true)) {
                throw ValidationException::withMessages(['estado' => 'Solo se versiona una cotización enviada, rechazada o reemplazada.']);
            }

            $versiones = Cotizacion::query()->where('folio', $origen->folio)->lockForUpdate()->get();

            if ($versiones->contains(fn (Cotizacion $c): bool => $c->estado === EstadoCotizacion::Borrador)) {
                throw ValidationException::withMessages(['estado' => 'Ya existe un borrador de esta cotización.']);
            }

            if ($versiones->contains(fn (Cotizacion $c): bool => in_array($c->estado, [EstadoCotizacion::Aceptada, EstadoCotizacion::Convertida], true))) {
                throw ValidationException::withMessages(['estado' => 'La cotización ya fue aceptada por el cliente.']);
            }

            $nueva = $origen->replicate(['uuid', 'estado', 'enviada_por', 'enviada_en', 'correo_envio', 'respondida_en', 'respuesta_ip', 'respuesta_agente', 'respondida_por', 'motivo_rechazo', 'pedido_id', 'convertida_por', 'convertida_en', 'cancelada_por', 'cancelada_en', 'motivo_cancelacion']);
            $nueva->forceFill([
                'uuid' => (string) Str::uuid(),
                'version' => (int) $versiones->max('version') + 1,
                'cotizacion_anterior_id' => $origen->id,
                'estado' => EstadoCotizacion::Borrador,
                'creado_por' => $usuario->id,
            ])->save();

            foreach ($origen->lineas()->get() as $linea) {
                $copia = $linea->replicate();
                $copia->forceFill(['cotizacion_id' => $nueva->id])->save();
            }

            $this->eventos->ejecutar($nueva, 'creada', "Versión {$nueva->version} creada a partir de la {$origen->version}", $usuario, null, EstadoCotizacion::Borrador->value, visibleCliente: false);
            $this->auditoria->registrar('versionar_cotizacion', 'comercial', $nueva, [], ['folio' => $nueva->folioVersion(), 'anterior' => $origen->folioVersion()], "Nueva versión {$nueva->folioVersion()}", usuario: $usuario);

            return $nueva;
        });
    }

    /**
     * @throws ValidationException
     */
    public function cancelar(Cotizacion $cotizacion, string $motivo, User $usuario): Cotizacion
    {
        return DB::transaction(function () use ($cotizacion, $motivo, $usuario): Cotizacion {
            $cotizacion = $this->bloquear($cotizacion);
            $anterior = $cotizacion->estado;
            $anterior->asegurarTransicionA(EstadoCotizacion::Cancelada);

            if ($anterior === EstadoCotizacion::Cancelada) {
                return $cotizacion;
            }

            $cotizacion->forceFill([
                'estado' => EstadoCotizacion::Cancelada,
                'cancelada_por' => $usuario->id,
                'cancelada_en' => CarbonImmutable::now(),
                'motivo_cancelacion' => mb_substr($motivo, 0, 500),
            ])->save();

            $this->eventos->ejecutar($cotizacion, 'estado', "Cotización cancelada: {$motivo}", $usuario, $anterior->value, EstadoCotizacion::Cancelada->value);
            $this->auditoria->registrar('cancelar_cotizacion', 'comercial', $cotizacion, ['estado' => $anterior->value], ['estado' => 'cancelada'], "Cotización {$cotizacion->folioVersion()} cancelada", $motivo, usuario: $usuario);

            return $cotizacion;
        });
    }

    /**
     * Respuesta del cliente (portal o enlace firmado). Solo la versión enviada vigente admite respuesta; responder
     * dos veces lo mismo es idempotente y cambiar de respuesta se rechaza.
     *
     * @throws ValidationException
     */
    public function responder(Cotizacion $cotizacion, bool $acepta, ?string $motivo, ?string $ip, ?string $agente, ?User $usuario = null): Cotizacion
    {
        return DB::transaction(function () use ($cotizacion, $acepta, $motivo, $ip, $agente, $usuario): Cotizacion {
            $cotizacion = $this->bloquear($cotizacion);
            $destino = $acepta ? EstadoCotizacion::Aceptada : EstadoCotizacion::Rechazada;

            if ($cotizacion->estado === $destino) {
                return $cotizacion;
            }

            if ($cotizacion->estado !== EstadoCotizacion::Enviada) {
                throw ValidationException::withMessages(['estado' => 'Esta cotización ya no admite respuesta.']);
            }

            if ($cotizacion->estaVencida()) {
                throw ValidationException::withMessages(['estado' => 'La vigencia de esta cotización terminó. Solicita una actualización.']);
            }

            $cotizacion->forceFill([
                'estado' => $destino,
                'respondida_en' => CarbonImmutable::now(),
                'respuesta_ip' => $ip,
                'respuesta_agente' => $agente !== null ? mb_substr($agente, 0, 255) : null,
                'respondida_por' => $usuario?->id,
                'motivo_rechazo' => $acepta ? null : ($motivo !== null ? mb_substr($motivo, 0, 500) : null),
            ])->save();

            $descripcion = $acepta ? 'El cliente aceptó la cotización' : 'El cliente rechazó la cotización'.($motivo ? ": {$motivo}" : '');
            $this->eventos->ejecutar($cotizacion, 'respuesta', $descripcion, $usuario, EstadoCotizacion::Enviada->value, $destino->value, datos: ['agente' => $cotizacion->respuesta_agente], ip: $ip);
            $this->auditoria->registrar($acepta ? 'aceptar_cotizacion' : 'rechazar_cotizacion', 'comercial', $cotizacion, ['estado' => 'enviada'], ['estado' => $destino->value], "Cotización {$cotizacion->folioVersion()}: {$destino->etiqueta()}", $motivo, ['ip_cliente' => $ip], $usuario);

            return $cotizacion;
        });
    }

    /**
     * @throws ValidationException
     */
    public function convertir(Cotizacion $cotizacion, User $usuario): Cotizacion
    {
        return DB::transaction(function () use ($cotizacion, $usuario): Cotizacion {
            $cotizacion = $this->bloquear($cotizacion);

            if ($cotizacion->estado === EstadoCotizacion::Convertida) {
                return $cotizacion;
            }

            if ($cotizacion->estado !== EstadoCotizacion::Aceptada || $cotizacion->pedido_id !== null) {
                throw ValidationException::withMessages(['estado' => 'Solo se convierte una cotización aceptada por el cliente.']);
            }

            $lineas = array_values($cotizacion->lineas()->with(['variante.producto.impuesto', 'impuesto'])->get()
                ->map(fn (LineaCotizacion $l): array => $this->lineaEntrada($l))->all());

            $pedido = $this->pedidos->crear(
                $cotizacion->cliente()->firstOrFail(), CanalPedido::Cotizacion, $lineas, $cotizacion->descuento_global_centavos, $usuario,
                ['notas' => "Cotización {$cotizacion->folioVersion()}: {$cotizacion->titulo}"],
            );

            if ($pedido->total_centavos !== $cotizacion->total_centavos) {
                throw ValidationException::withMessages(['total' => 'Los precios del catálogo cambiaron desde que se cotizó: emite una nueva versión antes de convertir.']);
            }

            $pedido = $this->pedidos->confirmar($pedido, $usuario);

            $cotizacion->forceFill([
                'estado' => EstadoCotizacion::Convertida,
                'pedido_id' => $pedido->id,
                'convertida_por' => $usuario->id,
                'convertida_en' => CarbonImmutable::now(),
            ])->save();

            $this->eventos->ejecutar($cotizacion, 'conversion', "Convertida en el pedido {$pedido->folio}", $usuario, EstadoCotizacion::Aceptada->value, EstadoCotizacion::Convertida->value, datos: ['pedido_id' => $pedido->id]);
            $this->auditoria->registrar('convertir_cotizacion', 'comercial', $cotizacion, ['estado' => 'aceptada'], ['estado' => 'convertida', 'pedido' => $pedido->folio], "Cotización {$cotizacion->folioVersion()} convertida en {$pedido->folio}", usuario: $usuario);

            return $cotizacion;
        });
    }

    /**
     * Enlace firmado de consulta pública; vence al terminar la vigencia.
     */
    public function enlacePublico(Cotizacion $cotizacion): string
    {
        return URL::temporarySignedRoute('cuenta.cotizaciones.consulta', $cotizacion->finVigencia(), ['cotizacion' => $cotizacion->uuid]);
    }

    /**
     * Costo estándar del renglón completo y su fuente; [null, null] si no hay forma de estimarlo.
     *
     * @return array{0: int|null, 1: string|null}
     */
    public function costoEstandar(?VarianteProducto $variante, string $cantidad): array
    {
        if ($variante === null) {
            return [null, null];
        }

        $receta = Receta::query()
            ->where('activo', true)
            ->where('producto_id', $variante->producto_id)
            ->where(fn ($q) => $q->where('variante_producto_id', $variante->id)->orWhereNull('variante_producto_id'))
            ->orderByRaw('variante_producto_id is null')
            ->with('versionActiva')
            ->get()
            ->first(fn (Receta $r): bool => $r->versionActiva !== null);

        if ($receta?->versionActiva !== null) {
            $total = $this->costeo->calcular($receta->versionActiva, $cantidad)->totalCentavos();

            if ($total !== null) {
                return [$total, 'receta'];
            }
        }

        return $variante->costo_estimado_centavos !== null
            ? [Decimal::importeCentavos(Decimal::normalizar($cantidad), (string) $variante->costo_estimado_centavos), 'variante']
            : [null, null];
    }

    /**
     * @return LineaEntrada
     */
    private function lineaEntrada(LineaCotizacion $linea): array
    {
        if ($linea->variante_producto_id !== null) {
            return [
                'variante' => $linea->variante,
                'cantidad' => Decimal::normalizar($linea->cantidad),
                'descuento_centavos' => $linea->descuento_linea_centavos,
                'personalizacion' => $linea->respuestas_personalizacion,
            ];
        }

        return [
            'concepto' => $linea->concepto,
            'descripcion' => $linea->descripcion,
            'sku' => $linea->sku,
            'cantidad' => Decimal::normalizar($linea->cantidad),
            'precio_lista_centavos' => $linea->precio_lista_centavos,
            'precio_incluye_impuestos' => $linea->precio_incluye_impuestos,
            'impuesto' => $linea->impuesto_id !== null ? Impuesto::query()->find($linea->impuesto_id) : null,
            'descuento_centavos' => $linea->descuento_linea_centavos,
        ];
    }

    private function bloquear(Cotizacion $cotizacion): Cotizacion
    {
        return Cotizacion::query()->whereKey($cotizacion->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  ResultadoImportes  $importes
     *
     * @throws ValidationException
     */
    private function asegurarAutorizacionDescuentos(array $importes, User $usuario): bool
    {
        $conDescuento = $importes['descuento_global_centavos'] > 0
            || array_sum(array_column($importes['lineas'], 'descuento_linea_centavos')) > 0;

        if ($conDescuento && ! $usuario->can('comercial.cotizaciones.autorizar_descuentos')) {
            throw ValidationException::withMessages(['descuento_global' => 'No tienes autorización para otorgar descuentos en cotizaciones.']);
        }

        return $conDescuento;
    }

    /**
     * @param  DatosCotizacion  $datos
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function encabezado(array $datos, PoliticaPosventa $politica): array
    {
        $hoy = CarbonImmutable::now(Formato::zonaHoraria())->startOfDay();

        if (! empty($datos['vigente_hasta'])) {
            $vigencia = CarbonImmutable::parse($datos['vigente_hasta'], Formato::zonaHoraria())->startOfDay();
        } elseif ($politica->dias_vigencia_cotizacion !== null) {
            $vigencia = $hoy->addDays($politica->dias_vigencia_cotizacion);
        } else {
            throw ValidationException::withMessages(['vigente_hasta' => 'Indica la vigencia: la vigencia predeterminada de cotizaciones está pendiente de configurar.']);
        }

        if ($vigencia->lessThan($hoy)) {
            throw ValidationException::withMessages(['vigente_hasta' => 'La vigencia no puede ser anterior a hoy.']);
        }

        return [
            'titulo' => mb_substr($datos['titulo'], 0, 160),
            'descripcion' => $datos['descripcion'] ?? null,
            'condiciones' => ($datos['condiciones'] ?? null) ?: $politica->condiciones_cotizacion,
            'notas_internas' => $datos['notas_internas'] ?? null,
            'vigente_hasta' => $vigencia->format('Y-m-d'),
        ];
    }

    /**
     * @param  ResultadoImportes  $importes
     * @return array<string, int>
     */
    private function totales(array $importes): array
    {
        return [
            'importe_bruto_centavos' => $importes['importe_bruto_centavos'],
            'descuento_global_centavos' => $importes['descuento_global_centavos'],
            'descuento_centavos' => $importes['descuento_centavos'],
            'subtotal_centavos' => $importes['subtotal_centavos'],
            'impuesto_centavos' => $importes['impuesto_centavos'],
            'total_centavos' => $importes['total_centavos'],
        ];
    }

    /**
     * @param  ResultadoImportes  $importes
     * @param  list<LineaEntrada>  $entradas
     */
    private function guardarLineas(Cotizacion $cotizacion, array $importes, array $entradas): void
    {
        $costoTotal = 0;
        $costoCompleto = true;

        foreach ($importes['lineas'] as $indice => $linea) {
            $variante = $entradas[$indice]['variante'] ?? null;
            [$costo, $fuente] = $this->costoEstandar($variante, $linea['cantidad']);
            $costoCompleto = $costoCompleto && $costo !== null;
            $costoTotal += $costo ?? 0;

            LineaCotizacion::query()->forceCreate([
                'cotizacion_id' => $cotizacion->id,
                'orden' => $linea['orden'],
                'variante_producto_id' => $linea['variante_producto_id'],
                'concepto' => $linea['concepto'],
                'descripcion' => $linea['descripcion'],
                'sku' => $linea['sku'],
                'cantidad' => $linea['cantidad'],
                'precio_lista_centavos' => $linea['precio_lista_centavos'],
                'precio_incluye_impuestos' => $linea['precio_incluye_impuestos'],
                'precio_unitario_centavos' => $linea['precio_unitario_centavos'],
                'impuesto_id' => $linea['impuesto_id'],
                'tasa_impuesto' => $linea['tasa_impuesto'],
                'descuento_linea_centavos' => $linea['descuento_linea_centavos'],
                'descuento_prorrateado_centavos' => $linea['descuento_prorrateado_centavos'],
                'importe_bruto_centavos' => $linea['importe_bruto_centavos'],
                'descuento_centavos' => $linea['descuento_centavos'],
                'subtotal_centavos' => $linea['subtotal_centavos'],
                'impuesto_centavos' => $linea['impuesto_centavos'],
                'total_centavos' => $linea['total_centavos'],
                'cargo_personalizacion_centavos' => $linea['cargo_personalizacion_centavos'],
                'personalizacion' => $linea['personalizacion'],
                'respuestas_personalizacion' => $entradas[$indice]['personalizacion'] ?? null,
                'costo_estandar_centavos' => $costo,
                'fuente_costo' => $fuente,
            ]);
        }

        $cotizacion->forceFill(['costo_estandar_centavos' => $costoCompleto ? $costoTotal : null])->save();
    }
}
