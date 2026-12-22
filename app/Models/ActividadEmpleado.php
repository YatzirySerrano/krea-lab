<?php

namespace App\Models;

use App\Enums\EstadoActividadEmpleado;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Actividad asignada a un empleado. `asignable` (polimórfica, nullable) queda reservada para vincular
 * en el futuro una orden de producción u otra entidad del ERP.
 *
 * @property int $id
 * @property int $empleado_id
 * @property string $titulo
 * @property string|null $descripcion
 * @property EstadoActividadEmpleado $estado
 * @property Carbon $fecha
 * @property Carbon|null $fecha_limite
 * @property Carbon|null $completada_en
 * @property string|null $asignable_type
 * @property int|null $asignable_id
 * @property int|null $asignada_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ActividadEmpleado extends Model
{
    use Auditable;

    protected $table = 'actividades_empleado';

    protected string $moduloAuditoria = 'personal';

    /**
     * @var list<string>
     */
    protected $fillable = ['empleado_id', 'titulo', 'descripcion', 'estado', 'fecha', 'fecha_limite', 'asignada_por'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['estado' => 'pendiente'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoActividadEmpleado::class,
            'fecha' => 'date',
            'fecha_limite' => 'date',
            'completada_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Empleado, $this>
     */
    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function asignable(): MorphTo
    {
        return $this->morphTo();
    }
}
