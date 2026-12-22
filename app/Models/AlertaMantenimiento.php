<?php

namespace App\Models;

use App\Enums\EstadoAlertaMantenimiento;
use App\Enums\MotivoAlertaMantenimiento;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alerta preventiva. Una sola abierta por plan (índice único sobre `plan_abierto_id`).
 *
 * @property int $id
 * @property int $maquina_id
 * @property int $plan_mantenimiento_id
 * @property int|null $plan_abierto_id
 * @property MotivoAlertaMantenimiento $motivo
 * @property string $mensaje
 * @property EstadoAlertaMantenimiento $estado
 * @property CarbonImmutable $generada_en
 * @property CarbonImmutable|null $atendida_en
 * @property int|null $atendida_por
 * @property int|null $mantenimiento_maquina_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class AlertaMantenimiento extends Model
{
    use Auditable;

    protected $table = 'alertas_mantenimiento';

    protected string $moduloAuditoria = 'maquinaria';

    /**
     * @var list<string>
     */
    protected $fillable = ['maquina_id', 'plan_mantenimiento_id', 'plan_abierto_id', 'motivo', 'mensaje', 'estado', 'generada_en'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'motivo' => MotivoAlertaMantenimiento::class,
            'estado' => EstadoAlertaMantenimiento::class,
            'generada_en' => 'datetime',
            'atendida_en' => 'datetime',
        ];
    }

    /**
     * Cierra la alerta (atendida o descartada) y libera el lugar de "alerta abierta" del plan.
     */
    public function cerrar(EstadoAlertaMantenimiento $estado, ?User $usuario, ?MantenimientoMaquina $mantenimiento = null): void
    {
        $this->forceFill([
            'estado' => $estado,
            'plan_abierto_id' => null,
            'atendida_en' => now(),
            'atendida_por' => $usuario?->id,
            'mantenimiento_maquina_id' => $mantenimiento?->id,
        ])->save();
    }

    /**
     * @return BelongsTo<Maquina, $this>
     */
    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class, 'maquina_id');
    }

    /**
     * @return BelongsTo<PlanMantenimiento, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanMantenimiento::class, 'plan_mantenimiento_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function atendidaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'atendida_por');
    }
}
