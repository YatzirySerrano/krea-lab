<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Tipo de incidencia administrable (se desactiva, no se elimina).
 *
 * @property int $id
 * @property string $nombre
 * @property string|null $descripcion
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TipoIncidencia extends Model
{
    use Auditable;

    protected $table = 'tipos_incidencia';

    protected string $moduloAuditoria = 'personal';

    /**
     * @var list<string>
     */
    protected $fillable = ['nombre', 'descripcion', 'activo'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['activo' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /**
     * @return HasMany<IncidenciaEmpleado, $this>
     */
    public function incidencias(): HasMany
    {
        return $this->hasMany(IncidenciaEmpleado::class, 'tipo_incidencia_id');
    }
}
