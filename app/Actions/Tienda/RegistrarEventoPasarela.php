<?php

namespace App\Actions\Tienda;

use App\Enums\EstadoProcesamientoEvento;
use App\Enums\PasarelaPago;
use App\Jobs\ProcesarEventoPasarela;
use App\Models\EventoPasarela;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

/**
 * Guarda un evento de la pasarela de forma idempotente y despacha su procesamiento.
 *
 * Openpay no envía un id de evento (docs/OPENPAY.md §5.3): la clave es
 * `sha256(tipo | transaction.id | transaction.status | event_date)` con índice único; un duplicado no se procesa
 * de nuevo. La carga útil se guarda cifrada (`encrypted:array`).
 */
class RegistrarEventoPasarela
{
    /**
     * @param  array<string, mixed>  $carga
     * @return EventoPasarela|null null si el evento es un duplicado.
     */
    public function ejecutar(PasarelaPago $pasarela, array $carga): ?EventoPasarela
    {
        $tipo = is_scalar($carga['type'] ?? null) ? mb_substr((string) $carga['type'], 0, 60) : 'desconocido';
        $transaccion = is_array($carga['transaction'] ?? null) ? $carga['transaction'] : [];
        $idCargo = is_scalar($transaccion['id'] ?? null) ? mb_substr((string) $transaccion['id'], 0, 64) : null;
        $estado = is_scalar($transaccion['status'] ?? null) ? (string) $transaccion['status'] : '';
        $fecha = is_scalar($carga['event_date'] ?? null) ? (string) $carga['event_date'] : '';

        try {
            $fechaEvento = $fecha !== '' ? CarbonImmutable::parse($fecha) : null;
        } catch (Throwable) {
            $fechaEvento = null;
        }

        try {
            $evento = EventoPasarela::query()->forceCreate([
                'pasarela' => $pasarela,
                'clave_idempotencia' => hash('sha256', implode('|', [$tipo, $idCargo ?? '', $estado, $fecha])),
                'tipo' => $tipo,
                'id_cargo_pasarela' => $idCargo,
                'fecha_evento' => $fechaEvento,
                'carga_util' => $carga,
                'estado_procesamiento' => EstadoProcesamientoEvento::Pendiente,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        ProcesarEventoPasarela::dispatch($evento->id);

        return $evento;
    }
}
