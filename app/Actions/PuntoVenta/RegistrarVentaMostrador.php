<?php

namespace App\Actions\PuntoVenta;

use App\Actions\Catalogo\Importe;
use App\Actions\Comercial\ReconocerVenta;
use App\Actions\Finanzas\RegistrarCobroCliente;
use App\Enums\CanalPedido;
use App\Enums\EstadoUsoPromocion;
use App\Enums\EstadoVentaMostrador;
use App\Enums\MetodoPago;
use App\Enums\TipoPagoMostrador;
use App\Models\AplicacionPromocion;
use App\Models\Cliente;
use App\Models\CuentaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\LineaVenta;
use App\Models\PagoSesionCaja;
use App\Models\SesionCaja;
use App\Models\User;
use App\Models\UsoCupon;
use App\Models\VentaSesionCaja;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Comercial\DescuentoAplicado;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Venta de mostrador (E01 con pagos mixtos) dentro de una sesión de caja abierta. En **una** transacción:
 * cotización con promociones bloqueadas → venta reconocida con salida de inventario (`ReconocerVenta`) → un cobro
 * por forma de pago aplicado al documento de la venta (`RegistrarCobroCliente`) → liga venta y pagos a la sesión →
 * registra el origen de las promociones y el uso de cupones. Si algo falla (p. ej. existencias agotadas por otra
 * venta simultánea) no queda ninguna fila (G7).
 *
 * Formas de pago: tarjeta (terminal externa, referencia de autorización; nunca datos de tarjeta) y transferencia con
 * monto explícito; el efectivo cubre el resto: `aplicado = total − Σ otros`, `cambio = recibido − aplicado`.
 *
 * Idempotente por `claveIdempotencia` del ticket: reintentar devuelve la misma venta.
 *
 * @phpstan-import-type LineaMostrador from CotizarVentaMostrador
 *
 * @phpstan-type PagoMostrador array{metodo: MetodoPago, monto_centavos?: int|null, recibido_centavos?: int|null, referencia?: string|null}
 */
class RegistrarVentaMostrador
{
    public function __construct(
        private readonly GestionarSesionesCaja $sesiones,
        private readonly CotizarVentaMostrador $cotizar,
        private readonly ReconocerVenta $reconocer,
        private readonly RegistrarCobroCliente $cobros,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @param  list<LineaMostrador>  $lineas
     * @param  list<PagoMostrador>  $pagos
     * @param  list<string>  $codigosCupon
     *
     * @throws ValidationException
     */
    public function ejecutar(
        SesionCaja $sesion,
        array $lineas,
        array $pagos,
        User $usuario,
        string $claveIdempotencia,
        ?Cliente $cliente = null,
        array $codigosCupon = [],
    ): VentaSesionCaja {
        $clave = "pos:{$claveIdempotencia}";

        if (($existente = VentaSesionCaja::query()->where('clave_idempotencia', $clave)->first()) !== null) {
            return $existente;
        }

        if ($sesion->usuario_id !== $usuario->id) {
            throw ValidationException::withMessages(['sesion' => 'Solo el cajero de la sesión puede vender en ella.']);
        }

        if (array_sum(array_column($lineas, 'descuento_manual_centavos')) > 0 && ! $usuario->can('punto_venta.descuentos.aplicar')) {
            throw ValidationException::withMessages(['lineas' => 'No tienes autorización para otorgar descuentos manuales.']);
        }

        try {
            return DB::transaction(function () use ($sesion, $lineas, $pagos, $usuario, $clave, $cliente, $codigosCupon): VentaSesionCaja {
                $sesion = $this->sesiones->bloquearAbierta($sesion);
                $caja = $sesion->caja;
                $cotizacion = $this->cotizar->ejecutar($lineas, $codigosCupon, $cliente, bloquear: true);

                if ($cotizacion['codigos_invalidos'] !== []) {
                    throw ValidationException::withMessages(['cupones' => 'Cupón no válido: '.implode(', ', $cotizacion['codigos_invalidos']).'.']);
                }

                $rechazadosCupon = array_filter($cotizacion['promociones']->rechazadas, fn ($r): bool => $r->codigoCupon !== null);

                if ($rechazadosCupon !== []) {
                    $primero = array_values($rechazadosCupon)[0];

                    throw ValidationException::withMessages(['cupones' => "El cupón {$primero->codigoCupon} no aplica: {$primero->motivo}"]);
                }

                $importes = $cotizacion['importes'];
                $total = $importes['total_centavos'];
                $cobros = $this->resolverPagos($pagos, $total, $caja->cuenta_efectivo_id, $caja->cuenta_tarjeta_id, $caja->cuenta_transferencia_id);
                $ahora = CarbonImmutable::now();

                $venta = $this->reconocer->ejecutar(
                    array_map(fn (array $linea): array => [...$linea, 'linea_pedido_id' => null], $importes['lineas']),
                    CanalPedido::PuntoVenta, $ahora, $clave, $usuario, cliente: $cliente, almacen: $caja->almacen,
                );

                $ventaSesion = VentaSesionCaja::query()->forceCreate([
                    'sesion_caja_id' => $sesion->id,
                    'venta_id' => $venta->id,
                    'estado' => EstadoVentaMostrador::Registrada,
                    'descuento_promociones_centavos' => $cotizacion['promociones']->descuentoTotalCentavos,
                    'descuento_manual_centavos' => $cotizacion['descuento_manual_centavos'],
                    'clave_idempotencia' => $clave,
                    'creado_por' => $usuario->id,
                ]);

                /** @var DocumentoSaldo $documento */
                $documento = DocumentoSaldo::query()->where('origen_type', $venta->getMorphClass())->where('origen_id', $venta->id)->firstOrFail();

                foreach ($cobros as $indice => $cobro) {
                    $pago = $this->cobros->ejecutar(
                        $cobro['cuenta'], $cobro['metodo'], $cobro['monto_centavos'], $ahora, "{$clave}:pago:{$indice}", $usuario,
                        cliente: $cliente, documento: $documento, referencia: $cobro['referencia'] ?? $venta->folio,
                        notas: "Ticket {$venta->folio} · {$sesion->folio}",
                    );

                    PagoSesionCaja::query()->forceCreate([
                        'sesion_caja_id' => $sesion->id,
                        'venta_sesion_caja_id' => $ventaSesion->id,
                        'pago_id' => $pago->id,
                        'tipo' => TipoPagoMostrador::Cobro,
                        'metodo' => $cobro['metodo'],
                        'monto_centavos' => $cobro['monto_centavos'],
                        'efectivo_recibido_centavos' => $cobro['recibido_centavos'],
                        'cambio_centavos' => $cobro['cambio_centavos'],
                        'referencia' => $cobro['referencia'],
                    ]);
                }

                $this->registrarPromociones($cotizacion['promociones']->aplicadas, $venta->id, $cliente, $clave);

                $this->auditoria->registrar(
                    accion: 'venta_mostrador',
                    modulo: 'punto_venta',
                    entidad: $venta,
                    valoresNuevos: [
                        'folio' => $venta->folio, 'sesion' => $sesion->folio, 'total_centavos' => $total,
                        'descuento_promociones_centavos' => $ventaSesion->descuento_promociones_centavos,
                        'descuento_manual_centavos' => $ventaSesion->descuento_manual_centavos,
                        'pagos' => array_map(fn (array $c): array => ['metodo' => $c['metodo']->value, 'monto_centavos' => $c['monto_centavos']], $cobros),
                    ],
                    descripcion: "Venta de mostrador {$venta->folio}",
                    usuario: $usuario,
                );

                return $ventaSesion;
            });
        } catch (UniqueConstraintViolationException $excepcion) {
            return VentaSesionCaja::query()->firstWhere('clave_idempotencia', $clave) ?? throw $excepcion;
        }
    }

    /**
     * @param  list<PagoMostrador>  $pagos
     * @return list<array{cuenta: CuentaFinanciera, metodo: MetodoPago, monto_centavos: int, recibido_centavos: int|null, cambio_centavos: int, referencia: string|null}>
     *
     * @throws ValidationException
     */
    private function resolverPagos(array $pagos, int $total, int $cuentaEfectivoId, ?int $cuentaTarjetaId, ?int $cuentaTransferenciaId): array
    {
        $efectivo = array_values(array_filter($pagos, fn (array $p): bool => $p['metodo'] === MetodoPago::Efectivo));
        $otros = array_values(array_filter($pagos, fn (array $p): bool => $p['metodo'] !== MetodoPago::Efectivo));

        if (count($efectivo) > 1) {
            throw ValidationException::withMessages(['pagos' => 'Registra el efectivo en una sola línea de pago.']);
        }

        $resueltos = [];
        $restante = $total;

        foreach ($otros as $indice => $pago) {
            $cuentaId = match ($pago['metodo']) {
                MetodoPago::Tarjeta => $cuentaTarjetaId,
                MetodoPago::Transferencia => $cuentaTransferenciaId,
                default => throw ValidationException::withMessages(["pagos.{$indice}.metodo" => 'Forma de pago no disponible en el mostrador.']),
            };

            if ($cuentaId === null) {
                throw ValidationException::withMessages(["pagos.{$indice}.metodo" => "Esta caja no tiene cuenta configurada para {$pago['metodo']->etiqueta()}."]);
            }

            $monto = (int) ($pago['monto_centavos'] ?? 0);
            $referencia = trim((string) ($pago['referencia'] ?? ''));

            if ($monto <= 0) {
                throw ValidationException::withMessages(["pagos.{$indice}.monto" => 'El monto debe ser mayor que cero.']);
            }

            if ($monto > $restante) {
                throw ValidationException::withMessages(["pagos.{$indice}.monto" => 'Los pagos con tarjeta o transferencia exceden el total.']);
            }

            if ($referencia === '') {
                throw ValidationException::withMessages(["pagos.{$indice}.referencia" => 'Captura la referencia o el número de autorización.']);
            }

            $resueltos[] = [
                'cuenta' => CuentaFinanciera::query()->findOrFail($cuentaId),
                'metodo' => $pago['metodo'],
                'monto_centavos' => $monto,
                'recibido_centavos' => null,
                'cambio_centavos' => 0,
                'referencia' => $referencia,
            ];
            $restante -= $monto;
        }

        if ($efectivo === []) {
            if ($restante > 0) {
                throw ValidationException::withMessages(['pagos' => 'Faltan $'.Importe::aPesos($restante).' por cobrar.']);
            }

            return $resueltos;
        }

        $recibido = (int) ($efectivo[0]['recibido_centavos'] ?? 0);

        if ($restante === 0) {
            throw ValidationException::withMessages(['pagos' => 'La venta ya está cubierta; quita el pago en efectivo.']);
        }

        if ($recibido < $restante) {
            throw ValidationException::withMessages(['pagos' => 'El efectivo recibido no cubre el total: faltan $'.Importe::aPesos($restante - $recibido).'.']);
        }

        $resueltos[] = [
            'cuenta' => CuentaFinanciera::query()->findOrFail($cuentaEfectivoId),
            'metodo' => MetodoPago::Efectivo,
            'monto_centavos' => $restante,
            'recibido_centavos' => $recibido,
            'cambio_centavos' => $recibido - $restante,
            'referencia' => null,
        ];

        return $resueltos;
    }

    /**
     * @param  list<DescuentoAplicado>  $aplicadas
     */
    private function registrarPromociones(array $aplicadas, int $ventaId, ?Cliente $cliente, string $clave): void
    {
        if ($aplicadas === []) {
            return;
        }

        $lineas = LineaVenta::query()->where('venta_id', $ventaId)->orderBy('id')->pluck('id')->values()->all();

        foreach ($aplicadas as $aplicada) {
            foreach ($aplicada->porLinea as $indice => $monto) {
                AplicacionPromocion::query()->forceCreate([
                    'promocion_id' => $aplicada->promocionId,
                    'cupon_id' => $aplicada->cuponId,
                    'venta_id' => $ventaId,
                    'linea_venta_id' => $lineas[$indice],
                    'cliente_id' => $cliente?->id,
                    'descuento_centavos' => $monto,
                    'estado' => EstadoUsoPromocion::Aplicado,
                ]);
            }

            if ($aplicada->cuponId !== null) {
                UsoCupon::query()->forceCreate([
                    'cupon_id' => $aplicada->cuponId,
                    'promocion_id' => $aplicada->promocionId,
                    'venta_id' => $ventaId,
                    'cliente_id' => $cliente?->id,
                    'descuento_centavos' => $aplicada->descuentoCentavos,
                    'estado' => EstadoUsoPromocion::Aplicado,
                    'clave_idempotencia' => "{$clave}:cupon:{$aplicada->cuponId}",
                ]);
            }
        }
    }
}
