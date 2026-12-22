<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Incidencia registrada a un empleado.
 *
 * @property int $id
 * @property int $empleado_id
 * @property int $tipo_incidencia_id
 * @property Carbon $fecha
 * @property string|null $descripcion
 * @property int|null $registrada_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class IncidenciaEmpleado extends Model
{
    use Auditable;

    protected $table = 'incidencias_empleado';

    protected string $moduloAuditoria = 'personal';

    /**
     * @var list<string>
     */
    protected $fillable = ['empleado_id', 'tipo_incidencia_id', 'fecha', 'descripcion', 'registrada_por'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['fecha' => 'date'];
    }

    /**
     * @return BelongsTo<Empleado, $this>
     */
    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    /**
     * @return BelongsTo<TipoIncidencia, $this>
     */
    public function tipo(): BelongsTo
    {
        return $this->belongsTo(TipoIncidencia::class, 'tipo_incidencia_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function registradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrada_por');
    }
}
