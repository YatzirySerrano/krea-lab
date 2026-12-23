<?php

namespace App\Jobs;

use App\Actions\Finanzas\RegistrarReembolso;
use App\Actions\Tienda\ConfirmarIntentoPago;
use App\Enums\EstadoCargoPasarela;
use App\Enums\EstadoProcesamientoEvento;
use App\Enums\EstadoReembolso;
use App\Models\EventoPasarela;
use App\Models\IntentoPago;
use App\Models\Reembolso;
use App\Services\Pagos\DiscrepanciaPagoPasarela;
use App\Services\Pagos\ErrorPasarela;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Procesa un evento de la pasarela (docs/OPENPAY.md §9.3 pasos 5 y 6). El cuerpo del evento es solo una pista: el
 * intento se resuelve por `transaction.id` u `order_id` y su estado se toma de la consulta al API
 * (`ConfirmarIntentoPago`), que verifica orden, monto y moneda.
 *
 * Resultado en `eventos_pasarela.estado_procesamiento`: `procesado`, `ignorado` (tipo sin transacción o sin intento
 * local) o `error` (discrepancia, falla de la pasarela, reembolso o contracargo sin registro local) para revisión
 * en el ERP, donde se puede reintentar.
 */
class ProcesarEventoPasarela implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $eventoId) {}

    public function handle(ConfirmarIntentoPago $confirmar, RegistrarReembolso $reembolsos): void
    {
        Context::add('origen_auditoria', 'webhook');

        $evento = EventoPasarela::query()->find($this->eventoId);

        if ($evento === null || $evento->estado_procesamiento !== EstadoProcesamientoEvento::Pendiente) {
            return;
        }

        $transaccion = $evento->carga_util['transaction'] ?? null;
        $idCargo = is_array($transaccion) && is_scalar($transaccion['id'] ?? null) ? (string) $transaccion['id'] : null;
        $orden = is_array($transaccion) && is_scalar($transaccion['order_id'] ?? null) ? (string) $transaccion['order_id'] : null;

        if ($idCargo === null) {
            $this->cerrar($evento, EstadoProcesamientoEvento::Ignorado, 'Evento sin transacción.');

            return;
        }

        $intento = IntentoPago::query()
            ->where('id_cargo_pasarela', $idCargo)
            ->when($orden !== null, fn ($q) => $q->orWhere('orden_id_pasarela', $orden))
            ->first();

        if ($intento === null) {
            $this->cerrar($evento, EstadoProcesamientoEvento::Ignorado, 'Sin intento de pago local para la transacción.');

            return;
        }

        try {
            $cargo = $confirmar->ejecutar($intento);
        } catch (DiscrepanciaPagoPasarela $excepcion) {
            $this->cerrar($evento, EstadoProcesamientoEvento::Error, $excepcion->getMessage());

            return;
        } catch (ErrorPasarela|ValidationException $excepcion) {
            $mensaje = $excepcion instanceof ValidationException ? collect($excepcion->errors())->flatten()->implode(' ') : $excepcion->getMessage();
            $this->cerrar($evento, EstadoProcesamientoEvento::Error, 'No se pudo confirmar con la pasarela: '.$mensaje);

            return;
        } catch (Throwable $excepcion) {
            report($excepcion);
            $this->cerrar($evento, EstadoProcesamientoEvento::Error, 'Error interno al procesar el evento.');

            return;
        }

        if ($cargo === null) {
            $this->cerrar($evento, EstadoProcesamientoEvento::Error, 'La pasarela no reporta el cargo.');

            return;
        }

        if ($cargo->estado === EstadoCargoPasarela::Reembolsado) {
            $locales = Reembolso::query()
                ->where('estado', '!=', EstadoReembolso::Fallido)
                ->where(fn ($q) => $q->where('intento_pago_id', $intento->id)->orWhereIn('pago_origen_id', $intento->pago()->select('id')));

            if (! (clone $locales)->exists()) {
                $this->cerrar($evento, EstadoProcesamientoEvento::Error, 'Reembolso en la pasarela sin registro local: concíliese en Finanzas.');

                return;
            }

            // Reembolso aplicado por la pasarela cuyo registro local quedó pendiente: se completa ahora.
            $pendiente = (clone $locales)->where('estado', EstadoReembolso::Solicitado)->first();

            if ($pendiente !== null) {
                try {
                    $reembolsos->completar($pendiente, $pendiente->autorizadoPor()->firstOrFail());
                } catch (ValidationException $excepcion) {
                    $this->cerrar($evento, EstadoProcesamientoEvento::Error, "Reembolso #{$pendiente->id} aplicado en la pasarela sin registro local: ".collect($excepcion->errors())->flatten()->implode(' '));

                    return;
                }
            }
        }

        if ($cargo->estado->esContracargo()) {
            $this->cerrar($evento, EstadoProcesamientoEvento::Error, 'Contracargo ('.$cargo->estado->value.'): requiere atención manual.');

            return;
        }

        $this->cerrar($evento, EstadoProcesamientoEvento::Procesado, null);
    }

    private function cerrar(EventoPasarela $evento, EstadoProcesamientoEvento $estado, ?string $error): void
    {
        $evento->forceFill([
            'estado_procesamiento' => $estado,
            'procesado_en' => CarbonImmutable::now(),
            'error' => $error !== null ? mb_substr($error, 0, 500) : null,
        ])->save();
    }
}
