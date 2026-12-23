<?php

namespace App\Actions\Tienda;

use App\Actions\Finanzas\RegistrarReembolso;
use App\Enums\EstadoCargoPasarela;
use App\Enums\EstadoIntentoPago;
use App\Enums\EstadoReembolso;
use App\Enums\MetodoIntentoPago;
use App\Enums\MotivoReembolso;
use App\Models\IntentoPago;
use App\Models\NotaCredito;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Pagos\ErrorPasarela;
use App\Services\Pagos\PasarelaPagos;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Reembolso de un cobro con tarjeta en la pasarela y su registro financiero con `RegistrarReembolso`
 * (FINANCIAL_RULES §5.3, docs/OPENPAY.md §6.1).
 *
 * - Solo tarjeta; tienda y SPEI se reembolsan por transferencia fuera de la pasarela (Finanzas).
 * - Un reembolso por cargo hasta verificar parciales múltiples en sandbox.
 * - Antes de llamar a la pasarela, con el pedido y el cobro bloqueados, se validan TODAS las reglas locales
 *   (anticipo disponible o nota de crédito del mismo cliente y venta) y se reserva el reembolso `solicitado` con la
 *   clave idempotente de la solicitud. Así dos solicitudes simultáneas no llegan ambas a Openpay y un doble envío
 *   de la misma solicitud no vuelve a llamar.
 * - La llamada externa va fuera de una transacción de BD. Confirmada, se guarda primero el id de la pasarela y luego
 *   se registra el pago de salida (`completar`). Si el registro falla, el reembolso queda `solicitado` con su id
 *   (recuperable desde Pagos en línea o al llegar `charge.refunded`) y en la auditoría.
 * - Rechazo definitivo de la pasarela → `fallido`. Error de comunicación (no se sabe si se aplicó) → sigue
 *   `solicitado`; al reintentar, pasado `MINUTOS_EN_PROCESO`, se consulta el cargo antes de volver a reembolsar.
 * - Antes de reconocer la venta reduce el anticipo; después exige la nota de crédito previa. La autorización
 *   (`finanzas.reembolsos.autorizar`) la verifica el controlador.
 */
class ReembolsarPagoEnPasarela
{
    /** Tiempo durante el que un reembolso `solicitado` sin respuesta se considera en curso. */
    public const int MINUTOS_EN_PROCESO = 10;

    public function __construct(
        private readonly PasarelaPagos $pasarela,
        private readonly RegistrarReembolso $reembolsos,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(
        IntentoPago $intento,
        int $montoCentavos,
        MotivoReembolso $motivo,
        string $descripcion,
        User $autorizadoPor,
        string $claveSolicitud,
        ?NotaCredito $notaCredito = null,
    ): Reembolso {
        $pago = $this->validarCobro($intento);

        if ($montoCentavos <= 0 || $montoCentavos > $pago->monto_centavos) {
            throw ValidationException::withMessages(['monto_centavos' => 'El monto debe ser mayor que cero y no exceder el cobro.']);
        }

        $pendiente = Reembolso::query()->where('pago_origen_id', $pago->id)->where('estado', EstadoReembolso::Solicitado)->first();

        if ($pendiente !== null) {
            return $this->reanudarPendiente($pendiente, $intento, $autorizadoPor);
        }

        $reservado = $this->reembolsos->reservar(
            pagoOrigen: $pago,
            montoCentavos: $montoCentavos,
            motivo: $motivo,
            autorizadoPor: $autorizadoPor,
            claveIdempotencia: $intento->pasarela->value.':reembolso:'.$claveSolicitud,
            notaCredito: $notaCredito,
            descripcion: $descripcion,
            intentoPago: $intento,
        );

        if (! $reservado->wasRecentlyCreated) {
            return match ($reservado->estado) {
                EstadoReembolso::Procesado => $reservado,
                EstadoReembolso::Solicitado => $this->reanudarPendiente($reservado, $intento, $autorizadoPor),
                EstadoReembolso::Fallido => throw ValidationException::withMessages(['monto_centavos' => 'Esta solicitud de reembolso ya fue rechazada por la pasarela.']),
            };
        }

        return $this->llamarPasarela($reservado, $intento, $pago, $autorizadoPor);
    }

    /**
     * Reembolso `solicitado` de una solicitud anterior: si la pasarela ya lo confirmó, solo falta el registro; si no
     * hubo respuesta, se espera `MINUTOS_EN_PROCESO` y luego se consulta el cargo antes de decidir.
     *
     * @throws ValidationException
     */
    public function reanudarPendiente(Reembolso $pendiente, IntentoPago $intento, User $usuario): Reembolso
    {
        if ($pendiente->id_reembolso_pasarela !== null) {
            return $this->completar($pendiente, $usuario);
        }

        if ($pendiente->created_at !== null && $pendiente->created_at->gt(CarbonImmutable::now()->subMinutes(self::MINUTOS_EN_PROCESO))) {
            throw ValidationException::withMessages(['monto_centavos' => 'Ya hay un reembolso de este cargo en proceso. Espera unos minutos y vuelve a consultar: no se enviará otro a la pasarela.']);
        }

        try {
            $cargo = $this->pasarela->obtenerCargo((string) $intento->id_cargo_pasarela);
        } catch (ErrorPasarela) {
            throw ValidationException::withMessages(['monto_centavos' => 'No se pudo consultar el cargo en la pasarela para verificar el reembolso pendiente. Inténtalo más tarde.']);
        }

        if ($cargo->estado === EstadoCargoPasarela::Reembolsado) {
            $this->reembolsos->anotarConfirmacionPasarela($pendiente, null, $usuario);

            return $this->completar($pendiente, $usuario);
        }

        $this->reembolsos->marcarFallido($pendiente, 'La pasarela no reporta el reembolso del cargo.', $usuario);

        throw ValidationException::withMessages(['monto_centavos' => 'El reembolso anterior no se aplicó en la pasarela. Vuelve a solicitarlo.']);
    }

    /**
     * @throws ValidationException
     */
    private function validarCobro(IntentoPago $intento): Pago
    {
        $pago = Pago::query()->where('intento_pago_id', $intento->id)->first();

        if ($intento->metodo !== MetodoIntentoPago::Tarjeta || $intento->estado !== EstadoIntentoPago::Completado || $pago === null || $intento->id_cargo_pasarela === null) {
            throw ValidationException::withMessages(['intento' => 'Solo se reembolsan en la pasarela cobros con tarjeta confirmados.']);
        }

        if ($intento->pasarela->value !== $this->pasarela->nombre()) {
            throw ValidationException::withMessages(['intento' => 'El cobro pertenece a otra pasarela.']);
        }

        return $pago;
    }

    /**
     * @throws ValidationException
     */
    private function llamarPasarela(Reembolso $reservado, IntentoPago $intento, Pago $pago, User $usuario): Reembolso
    {
        try {
            $resultado = $this->pasarela->reembolsarCargo(
                (string) $intento->id_cargo_pasarela,
                $reservado->monto_centavos === $pago->monto_centavos ? null : $reservado->monto_centavos,
                (string) $reservado->descripcion,
            );
        } catch (ErrorPasarela $error) {
            if ($error->recuperable) {
                $this->auditoria->registrar('reembolso_sin_respuesta', 'finanzas', $reservado, [], ['estado' => $reservado->estado->value], "Sin respuesta de la pasarela para el reembolso #{$reservado->id}", $error->idPeticion, usuario: $usuario);

                throw ValidationException::withMessages(['monto_centavos' => 'La pasarela no respondió. El reembolso quedó pendiente de verificación: vuelve a intentarlo en unos minutos y se consultará el cargo antes de reembolsar otra vez.']);
            }

            $this->reembolsos->marcarFallido($reservado, 'Rechazado por la pasarela'.($error->codigoError !== null ? " (código {$error->codigoError})" : ''), $usuario);

            throw ValidationException::withMessages(['monto_centavos' => 'La pasarela no aplicó el reembolso'.($error->codigoError !== null ? " (código {$error->codigoError})" : '').'.']);
        }

        $this->reembolsos->anotarConfirmacionPasarela($reservado, $resultado->idReembolsoPasarela, $usuario);

        return $this->completar($reservado->refresh(), $usuario);
    }

    /**
     * Registro contable de un reembolso ya aplicado por la pasarela. Si falla, el dinero ya salió: queda `solicitado`
     * con el id de la pasarela y se avisa con un mensaje que lo deja claro.
     *
     * @throws ValidationException
     */
    private function completar(Reembolso $reembolso, User $usuario): Reembolso
    {
        try {
            return $this->reembolsos->completar($reembolso, $usuario);
        } catch (ValidationException $excepcion) {
            $motivo = collect($excepcion->errors())->flatten()->implode(' ');
            $this->auditoria->registrar('reembolso_pendiente_registro', 'finanzas', $reembolso, [], ['estado' => EstadoReembolso::Solicitado->value, 'id_reembolso_pasarela' => $reembolso->id_reembolso_pasarela], "Reembolso #{$reembolso->id} aplicado en la pasarela sin registro local", mb_substr($motivo, 0, 500), usuario: $usuario);

            throw ValidationException::withMessages(['monto_centavos' => "La pasarela aplicó el reembolso #{$reembolso->id}, pero no se pudo registrar: {$motivo} Quedó pendiente; complétalo desde Pagos en línea cuando se corrija."]);
        }
    }
}
