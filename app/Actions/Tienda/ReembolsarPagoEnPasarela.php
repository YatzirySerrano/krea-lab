<?php

namespace App\Actions\Tienda;

use App\Actions\Finanzas\RegistrarReembolso;
use App\Enums\EstadoIntentoPago;
use App\Enums\MetodoIntentoPago;
use App\Enums\MotivoReembolso;
use App\Models\IntentoPago;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\User;
use App\Services\Pagos\ErrorPasarela;
use App\Services\Pagos\PasarelaPagos;
use Illuminate\Validation\ValidationException;

/**
 * Reembolso de un cobro con tarjeta en la pasarela y su registro financiero con `RegistrarReembolso`
 * (FINANCIAL_RULES §5.3, docs/OPENPAY.md §6.1).
 *
 * - Solo tarjeta; tienda y SPEI se reembolsan por transferencia fuera de la pasarela (Finanzas).
 * - Un reembolso por cargo hasta verificar parciales múltiples en sandbox.
 * - Primero la pasarela; con su id (`id_reembolso_pasarela`, único) se registra el pago de salida en la misma
 *   solicitud. Si el registro local fallara, el evento `charge.refunded` queda en error para conciliarlo en el ERP.
 * - Antes de reconocer la venta reduce el anticipo; después exige la nota de crédito previa (la valida
 *   `RegistrarReembolso`). La autorización (`finanzas.reembolsos.autorizar`) la verifica el controlador.
 */
class ReembolsarPagoEnPasarela
{
    public function __construct(
        private readonly PasarelaPagos $pasarela,
        private readonly RegistrarReembolso $reembolsos,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(IntentoPago $intento, int $montoCentavos, MotivoReembolso $motivo, string $descripcion, User $autorizadoPor): Reembolso
    {
        $pago = Pago::query()->where('intento_pago_id', $intento->id)->first();

        if ($intento->metodo !== MetodoIntentoPago::Tarjeta || $intento->estado !== EstadoIntentoPago::Completado || $pago === null || $intento->id_cargo_pasarela === null) {
            throw ValidationException::withMessages(['intento' => 'Solo se reembolsan en la pasarela cobros con tarjeta confirmados.']);
        }

        if ($intento->pasarela->value !== $this->pasarela->nombre()) {
            throw ValidationException::withMessages(['intento' => 'El cobro pertenece a otra pasarela.']);
        }

        if (Reembolso::query()->where('pago_origen_id', $pago->id)->exists()) {
            throw ValidationException::withMessages(['monto' => 'Este cargo ya tiene un reembolso: Openpay no confirma reembolsos parciales múltiples (pendiente de verificar en sandbox).']);
        }

        if ($montoCentavos <= 0 || $montoCentavos > $pago->monto_centavos) {
            throw ValidationException::withMessages(['monto' => 'El monto debe ser mayor que cero y no exceder el cobro.']);
        }

        // La llamada externa va fuera de una transacción de BD: un rollback local no deshace el reembolso en Openpay.
        try {
            $resultado = $this->pasarela->reembolsarCargo((string) $intento->id_cargo_pasarela, $montoCentavos === $pago->monto_centavos ? null : $montoCentavos, $descripcion);
        } catch (ErrorPasarela $error) {
            throw ValidationException::withMessages(['monto' => 'La pasarela no aplicó el reembolso'.($error->codigoError !== null ? " (código {$error->codigoError})" : '').'.']);
        }

        return $this->reembolsos->ejecutar(
            pagoOrigen: $pago,
            montoCentavos: $montoCentavos,
            motivo: $motivo,
            autorizadoPor: $autorizadoPor,
            claveIdempotencia: $intento->pasarela->value.':reembolso:'.$intento->uuid,
            idReembolsoPasarela: $resultado->idReembolsoPasarela !== '' ? $resultado->idReembolsoPasarela : null,
            descripcion: $descripcion,
            intentoPago: $intento,
        );
    }
}
