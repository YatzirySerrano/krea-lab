<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Plan preventivo por horas y/o días. La base (horómetro y fecha) se reinicia al completar un mantenimiento del plan.
 *
 * @property int $id
 * @property int $maquina_id
 * @property string $descripcion
 * @property string|null $cada_horas
 * @property int|null $cada_dias
 * @property string $aviso_anticipado_porcentaje
 * @property string $horometro_base_horas
 * @property CarbonImmutable $fecha_base
 * @property bool $activo
 * @property int|null $creado_por
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class PlanMantenimiento extends Model
{
    use Auditable;

    protected $table = 'planes_mantenimiento';

    protected string $moduloAuditoria = 'maquinaria';

    /**
     * @var list<string>
     */
    protected $fillable = ['maquina_id', 'descripcion', 'cada_horas', 'cada_dias', 'aviso_anticipado_porcentaje', 'horometro_base_horas', 'fecha_base', 'activo', 'creado_por'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cada_horas' => 'decimal:4',
            'cada_dias' => 'integer',
            'aviso_anticipado_porcentaje' => 'decimal:6',
            'horometro_base_horas' => 'decimal:4',
            'fecha_base' => 'date',
            'activo' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Maquina, $this>
     */
    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class, 'maquina_id');
    }

    /**
     * @return HasMany<AlertaMantenimiento, $this>
     */
    public function alertas(): HasMany
    {
        return $this->hasMany(AlertaMantenimiento::class, 'plan_mantenimiento_id');
    }
}
