<?php

namespace App\Models;

use App\Enums\EstadoSolicitudAusencia;
use App\Enums\TipoAusencia;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Solicitud de vacaciones, permiso o ausencia. `dias` = días naturales del periodo (inclusive).
 *
 * @property int $id
 * @property int $empleado_id
 * @property TipoAusencia $tipo
 * @property Carbon $fecha_inicio
 * @property Carbon $fecha_fin
 * @property int $dias
 * @property string|null $motivo
 * @property EstadoSolicitudAusencia $estado
 * @property int|null $solicitada_por
 * @property int|null $resuelta_por
 * @property Carbon|null $resuelta_en
 * @property string|null $comentario_resolucion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SolicitudAusencia extends Model
{
    use Auditable;

    protected $table = 'solicitudes_ausencia';

    protected string $moduloAuditoria = 'personal';

    /**
     * @var list<string>
     */
    protected $fillable = ['empleado_id', 'tipo', 'fecha_inicio', 'fecha_fin', 'dias', 'motivo', 'solicitada_por'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['estado' => 'solicitada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoAusencia::class,
            'estado' => EstadoSolicitudAusencia::class,
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
            'dias' => 'integer',
            'resuelta_en' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitada_por');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelta_por');
    }
}
