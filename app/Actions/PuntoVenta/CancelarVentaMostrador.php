<?php

namespace App\Actions\PuntoVenta;

use App\Actions\Catalogo\Importe;
use App\Actions\Comercial\CrearNotaCredito;
use App\Actions\Finanzas\RegistrarReembolso;
use App\Enums\EstadoUsoPromocion;
use App\Enums\EstadoVentaMostrador;
use App\Enums\MetodoPago;
use App\Enums\MotivoNotaCredito;
use App\Enums\MotivoReembolso;
use App\Enums\TipoMovimientoInventario;
use App\Enums\TipoPagoMostrador;
use App\Models\AplicacionPromocion;
use App\Models\CuentaFinanciera;
use App\Models\LineaVenta;
use App\Models\MovimientoInventario;
use App\Models\PagoSesionCaja;
use App\Models\User;
use App\Models\UsoCupon;
use App\Models\Venta;
use App\Models\VentaSesionCaja;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Finanzas\RangoComercial;
use App\Services\Inventario\ServicioInventario;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancelación de una venta de mostrador **del día** y de una sesión **abierta**, por reversa (nunca se borra nada):
 * nota de crédito interna por todas las líneas (devolución revendible: reingresa el inventario), un reembolso por
 * cada cobro a la misma cuenta y forma de pago (el efectivo sale del cajón), y los usos de promociones y cupones
 * pasan a `revertido` (liberan el límite). La venta original queda intacta; las ventas netas bajan en la fecha de
 * la nota (FINANCIAL_RULES §5.2–5.3).
 *
 * Un ticket de total cero (promoción del 100 %) no lleva nota de crédito ni reembolso (no hay importe que revertir),
 * pero sus existencias sí vuelven: cada salida de la venta reingresa como `devolucion_cliente` a la fila (ubicación y
 * lote) de la que salió, con clave `pos-cancelacion:{venta_sesion}:{clave de la salida}`.
 *
 * La autorización (`punto_venta.ventas.cancelar`, sensible) la verifica la policy del controlador.
 */
class CancelarVentaMostrador
{
    public function __construct(
        private readonly GestionarSesionesCaja $sesiones,
        private readonly CrearNotaCredito $notas,
        private readonly RegistrarReembolso $reembolsos,
        private readonly RegistradorAuditoria $auditoria,
        private readonly ServicioInventario $inventario,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(VentaSesionCaja $ventaSesion, string $motivo, User $usuario): VentaSesionCaja
    {
        return DB::transaction(function () use ($ventaSesion, $motivo, $usuario): VentaSesionCaja {
            $sesion = $this->sesiones->bloquearAbierta($ventaSesion->sesion);

            /** @var VentaSesionCaja $ventaSesion */
            $ventaSesion = VentaSesionCaja::query()->with('venta.lineas')->whereKey($ventaSesion->id)->lockForUpdate()->firstOrFail();

            if ($ventaSesion->estado === EstadoVentaMostrador::Cancelada) {
                return $ventaSesion;
            }

            $venta = $ventaSesion->venta;

            if (RangoComercial::diaComercial($venta->reconocida_en) !== RangoComercial::diaComercial(CarbonImmutable::now())) {
                throw ValidationException::withMessages(['venta' => 'Solo se cancelan ventas del día; para ventas anteriores registra una devolución.']);
            }

            if ($venta->notasCredito()->exists()) {
                throw ValidationException::withMessages(['venta' => 'La venta ya tiene notas de crédito; regístralo como devolución.']);
            }

            $cobros = PagoSesionCaja::query()->with('pago')->where('venta_sesion_caja_id', $ventaSesion->id)->where('tipo', TipoPagoMostrador::Cobro)->orderBy('id')->get();
            $efectivo = (int) $cobros->where('metodo', MetodoPago::Efectivo)->sum('monto_centavos');
            $cuentaEfectivo = CuentaFinanciera::query()->findOrFail($sesion->caja->cuenta_efectivo_id);
            $disponible = $this->sesiones->saldoActual($cuentaEfectivo);

            if ($efectivo > $disponible) {
                throw ValidationException::withMessages(['venta' => 'No hay efectivo suficiente en la caja para reembolsar ($'.Importe::aPesos($disponible).').']);
            }

            $clave = "pos-cancelacion:{$ventaSesion->id}";
            $nota = null;

            if ($venta->total_centavos > 0) {
                $nota = $this->notas->ejecutar(
                    $venta, MotivoNotaCredito::Devolucion,
                    array_values($venta->lineas->map(fn (LineaVenta $l): array => ['linea_venta_id' => $l->id, 'cantidad' => $l->cantidad, 'revendible' => true])->all()),
                    $usuario, $clave, "Cancelación de venta de mostrador: {$motivo}",
                );

                foreach ($cobros as $cobro) {
                    $reembolso = $this->reembolsos->ejecutar(
                        $cobro->pago, $cobro->monto_centavos, MotivoReembolso::Cancelacion, $usuario, "{$clave}:pago:{$cobro->pago_id}",
                        notaCredito: $nota, cuenta: $cobro->pago->cuenta, metodo: $cobro->metodo, descripcion: $motivo, sesionCaja: $sesion,
                    );

                    PagoSesionCaja::query()->forceCreate([
                        'sesion_caja_id' => $sesion->id,
                        'venta_sesion_caja_id' => $ventaSesion->id,
                        'pago_id' => $reembolso->pago_salida_id,
                        'tipo' => TipoPagoMostrador::Reembolso,
                        'metodo' => $cobro->metodo,
                        'monto_centavos' => $cobro->monto_centavos,
                        'referencia' => $cobro->referencia,
                    ]);
                }
            } else {
                $this->reintegrarExistencias($venta, $clave, $motivo, $usuario);
            }

            foreach (AplicacionPromocion::query()->where('venta_id', $venta->id)->where('estado', EstadoUsoPromocion::Aplicado)->get() as $aplicacion) {
                $aplicacion->forceFill(['estado' => EstadoUsoPromocion::Revertido])->save();
            }

            foreach (UsoCupon::query()->where('venta_id', $venta->id)->where('estado', EstadoUsoPromocion::Aplicado)->get() as $uso) {
                $uso->forceFill(['estado' => EstadoUsoPromocion::Revertido])->save();
            }

            $ventaSesion->forceFill([
                'estado' => EstadoVentaMostrador::Cancelada,
                'nota_credito_id' => $nota?->id,
                'motivo_cancelacion' => $motivo,
                'cancelada_por' => $usuario->id,
                'cancelada_en' => CarbonImmutable::now(),
            ])->save();

            $this->auditoria->registrar(
                accion: 'cancelar_venta_mostrador',
                modulo: 'punto_venta',
                entidad: $venta,
                valoresNuevos: ['folio' => $venta->folio, 'nota_credito' => $nota?->folio, 'total_centavos' => $venta->total_centavos],
                descripcion: "Cancelación de la venta de mostrador {$venta->folio}",
                usuario: $usuario,
                motivo: $motivo,
            );

            return $ventaSesion;
        });
    }

    /**
     * Reingresa cada salida de inventario de la venta (sin documento financiero) a su fila de origen.
     */
    private function reintegrarExistencias(Venta $venta, string $clave, string $motivo, User $usuario): void
    {
        $salidas = MovimientoInventario::query()
            ->where('origen_type', $venta->getMorphClass())
            ->where('origen_id', $venta->id)
            ->where('tipo', TipoMovimientoInventario::SalidaVenta)
            ->orderBy('id')
            ->get()
            ->groupBy(fn (MovimientoInventario $salida): string => (string) preg_replace('/:p\d+$/', '', (string) $salida->clave_idempotencia));

        foreach ($salidas as $claveSalida => $piezas) {
            $cantidad = '0';

            foreach ($piezas as $pieza) {
                $cantidad = Decimal::sumar($cantidad, Decimal::negar(Decimal::normalizar($pieza->cantidad)));
            }

            $this->inventario->reintegrarEnOrigen(
                $piezas, TipoMovimientoInventario::DevolucionCliente, $cantidad, "{$clave}:{$claveSalida}",
                origen: $venta, motivo: "Cancelación de la venta de mostrador {$venta->folio}: {$motivo}", usuario: $usuario,
            );
        }
    }
}
