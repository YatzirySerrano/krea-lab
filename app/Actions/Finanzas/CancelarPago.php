<?php

namespace App\Actions\Finanzas;

use App\Actions\Comercial\ActualizarEstadoPagoPedido;
use App\Actions\Comercial\RegistrarEventoPedido;
use App\Enums\EstadoAplicacion;
use App\Enums\EstadoPago;
use App\Enums\NaturalezaDocumento;
use App\Models\AplicacionPago;
use App\Models\DocumentoSaldo;
use App\Models\MovimientoFinanciero;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cancela un pago registrado por error con **asiento de reversa** (FINANCIAL_RULES §10–11): crea un pago espejo
 * (dirección contraria, mismo tipo y monto, `revierte_a_id`) con su movimiento inverso fechado hoy en el periodo
 * abierto; el original pasa a `cancelado` y nada se borra.
 *
 * Solo procede si el pago no tiene aplicaciones activas ni reembolsos y no es la salida de un reembolso.
 * Un préstamo recibido solo se cancela si su documento no tiene abonos; el documento se cancela con él.
 */
class CancelarPago
{
    public function __construct(
        private readonly AsegurarPeriodoAbierto $periodos,
        private readonly RegistrarMovimientoFinanciero $movimientos,
        private readonly CancelarDocumentoSaldo $cancelarDocumento,
        private readonly ActualizarEstadoPagoPedido $estadoPago,
        private readonly RegistrarEventoPedido $eventos,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(Pago $pago, string $motivo, User $usuario): Pago
    {
        return DB::transaction(function () use ($pago, $motivo, $usuario): Pago {
            $ahora = CarbonImmutable::now();
            $periodo = $this->periodos->ejecutar($ahora);
            $pedido = $pago->pedido_id !== null ? Pedido::query()->whereKey($pago->pedido_id)->lockForUpdate()->first() : null;

            /** @var Pago $pago */
            $pago = Pago::query()->with('categoria')->whereKey($pago->id)->lockForUpdate()->firstOrFail();
            $this->validar($pago);

            $prestamo = DocumentoSaldo::query()
                ->where('naturaleza', NaturalezaDocumento::Prestamo)
                ->where('origen_type', $pago->getMorphClass())
                ->where('origen_id', $pago->id)
                ->first();

            if ($prestamo !== null) {
                $this->cancelarDocumento->ejecutar($prestamo, $motivo, $usuario, permitirPrestamo: true);
            }

            $espejo = Pago::query()->forceCreate([
                'folio' => $pago->folio.'-R',
                'uuid' => (string) Str::uuid(),
                'direccion' => $pago->direccion->opuesta(),
                'tipo' => $pago->tipo,
                'cuenta_financiera_id' => $pago->cuenta_financiera_id,
                'metodo' => $pago->metodo,
                'monto_centavos' => $pago->monto_centavos,
                'saldo_no_aplicado_centavos' => 0,
                'fecha_pago' => $ahora,
                'pedido_id' => $pago->pedido_id,
                'contraparte_type' => $pago->contraparte_type,
                'contraparte_id' => $pago->contraparte_id,
                'categoria_financiera_id' => $pago->categoria_financiera_id,
                'referencia' => $pago->folio,
                'notas' => mb_substr("Reversa: {$motivo}", 0, 500),
                'clave_idempotencia' => "reversa:{$pago->uuid}",
                'periodo_financiero_id' => $periodo->id,
                'estado' => EstadoPago::Cancelado,
                'revierte_a_id' => $pago->id,
                'creado_por' => $usuario->id,
            ]);

            /** @var MovimientoFinanciero $original */
            $original = MovimientoFinanciero::query()
                ->where('origen_type', $pago->getMorphClass())
                ->where('origen_id', $pago->id)
                ->firstOrFail();

            $this->movimientos->ejecutar(
                $espejo, $pago->cuenta, $original->tipo->opuesto(), $pago->monto_centavos, $ahora,
                $original->categoria, $periodo, $original, $usuario,
            );

            $anteriores = ['estado' => $pago->estado->value, 'saldo_no_aplicado_centavos' => $pago->saldo_no_aplicado_centavos];
            $pago->forceFill([
                'estado' => EstadoPago::Cancelado,
                'saldo_no_aplicado_centavos' => 0,
                'motivo_cancelacion' => $motivo,
                'cancelado_por' => $usuario->id,
                'cancelado_en' => $ahora,
            ])->save();

            $this->auditoria->registrar(
                accion: 'cancelar_pago',
                modulo: 'finanzas',
                entidad: $pago,
                valoresAnteriores: $anteriores,
                valoresNuevos: ['estado' => EstadoPago::Cancelado->value, 'reversa' => $espejo->folio],
                descripcion: "Cancelación del pago {$pago->folio}",
                motivo: $motivo,
                usuario: $usuario,
            );

            if ($pedido !== null) {
                $this->eventos->ejecutar($pedido, 'cancelacion_pago', "Pago {$pago->folio} cancelado: {$motivo}", $usuario, datos: ['pago_id' => $pago->id]);
                $this->estadoPago->ejecutar($pedido, $usuario);
            }

            return $pago;
        });
    }

    private function validar(Pago $pago): void
    {
        if ($pago->estado !== EstadoPago::Registrado || $pago->revierte_a_id !== null) {
            throw ValidationException::withMessages(['estado' => 'El pago ya está cancelado.']);
        }

        if (AplicacionPago::query()->where('pago_id', $pago->id)->where('estado', EstadoAplicacion::Activa)->exists()) {
            throw ValidationException::withMessages(['estado' => 'El pago ya se aplicó a documentos; no se puede cancelar.']);
        }

        if (Reembolso::query()->where('pago_origen_id', $pago->id)->orWhere('pago_salida_id', $pago->id)->exists()) {
            throw ValidationException::withMessages(['estado' => 'El pago tiene reembolsos asociados; no se puede cancelar.']);
        }
    }
}
