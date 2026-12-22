<?php

namespace App\Actions\Personal;

use App\Enums\EstadoSolicitudAusencia;
use App\Enums\TipoAusencia;
use App\Models\Empleado;
use App\Models\SolicitudAusencia;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Flujo de solicitudes de ausencia: solicitada → aprobada | rechazada | cancelada.
 *
 * - `dias` son días naturales del periodo (inclusive); no descuenta fines de semana ni días festivos.
 * - Un empleado no puede tener dos solicitudes vigentes (solicitada o aprobada) que se traslapen.
 * - No calcula saldos de vacaciones de ley: es un registro operativo.
 */
class GestionarAusencias
{
    public function __construct(private readonly RegistradorAuditoria $auditoria) {}

    public function solicitar(Empleado $empleado, TipoAusencia $tipo, string $fechaInicio, string $fechaFin, ?string $motivo, User $actor): SolicitudAusencia
    {
        if (! $empleado->estaActivo()) {
            throw ValidationException::withMessages(['empleado_id' => 'El empleado está dado de baja.']);
        }

        $inicio = CarbonImmutable::parse($fechaInicio)->startOfDay();
        $fin = CarbonImmutable::parse($fechaFin)->startOfDay();

        return DB::transaction(function () use ($empleado, $tipo, $inicio, $fin, $motivo, $actor): SolicitudAusencia {
            Empleado::query()->whereKey($empleado->id)->lockForUpdate()->first();

            $traslape = $empleado->solicitudesAusencia()
                ->whereIn('estado', [EstadoSolicitudAusencia::Solicitada->value, EstadoSolicitudAusencia::Aprobada->value])
                ->whereDate('fecha_inicio', '<=', $fin->toDateString())
                ->whereDate('fecha_fin', '>=', $inicio->toDateString())
                ->exists();

            if ($traslape) {
                throw ValidationException::withMessages(['fecha_inicio' => 'El periodo se traslapa con otra solicitud pendiente o aprobada del empleado.']);
            }

            return SolicitudAusencia::query()->create([
                'empleado_id' => $empleado->id,
                'tipo' => $tipo,
                'fecha_inicio' => $inicio->toDateString(),
                'fecha_fin' => $fin->toDateString(),
                'dias' => (int) $inicio->diffInDays($fin) + 1,
                'motivo' => $motivo,
                'solicitada_por' => $actor->id,
            ]);
        });
    }

    public function aprobar(SolicitudAusencia $solicitud, User $actor, ?string $comentario): void
    {
        $this->resolver($solicitud, EstadoSolicitudAusencia::Aprobada, 'aprobar', $actor, $comentario);
    }

    public function rechazar(SolicitudAusencia $solicitud, User $actor, string $comentario): void
    {
        $this->resolver($solicitud, EstadoSolicitudAusencia::Rechazada, 'rechazar', $actor, $comentario);
    }

    public function cancelar(SolicitudAusencia $solicitud, User $actor, ?string $comentario): void
    {
        $this->resolver($solicitud, EstadoSolicitudAusencia::Cancelada, 'cancelar', $actor, $comentario);
    }

    private function resolver(SolicitudAusencia $solicitud, EstadoSolicitudAusencia $nuevo, string $accion, User $actor, ?string $comentario): void
    {
        DB::transaction(function () use ($solicitud, $nuevo, $accion, $actor, $comentario): void {
            $bloqueada = SolicitudAusencia::query()->whereKey($solicitud->id)->lockForUpdate()->firstOrFail();
            $anterior = $bloqueada->estado;

            $permitido = match ($nuevo) {
                EstadoSolicitudAusencia::Aprobada, EstadoSolicitudAusencia::Rechazada => $anterior === EstadoSolicitudAusencia::Solicitada,
                EstadoSolicitudAusencia::Cancelada => in_array($anterior, [EstadoSolicitudAusencia::Solicitada, EstadoSolicitudAusencia::Aprobada], true),
                default => false,
            };

            if (! $permitido) {
                throw ValidationException::withMessages(['estado' => "La solicitud está {$anterior->etiqueta()} y ya no admite ese cambio."]);
            }

            $bloqueada->forceFill([
                'estado' => $nuevo,
                'resuelta_por' => $actor->id,
                'resuelta_en' => now(),
                'comentario_resolucion' => $comentario,
            ])->saveQuietly();

            $this->auditoria->registrar(
                accion: $accion,
                modulo: 'personal',
                entidad: $bloqueada,
                valoresAnteriores: ['estado' => $anterior->value],
                valoresNuevos: ['estado' => $nuevo->value],
                descripcion: "Solicitud de ausencia #{$bloqueada->id} ({$bloqueada->tipo->etiqueta()}): {$nuevo->etiqueta()}",
                motivo: $comentario,
                contexto: ['empleado_id' => $bloqueada->empleado_id],
            );

            $solicitud->setRawAttributes($bloqueada->getAttributes(), true);
        });
    }
}
