<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Departamento del personal (catálogo administrable; se desactiva, no se elimina).
 *
 * @property int $id
 * @property string $nombre
 * @property string|null $descripcion
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Departamento extends Model
{
    use Auditable;

    protected $table = 'departamentos';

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
     * @return HasMany<Puesto, $this>
     */
    public function puestos(): HasMany
    {
        return $this->hasMany(Puesto::class, 'departamento_id');
    }

    /**
     * @return HasMany<Empleado, $this>
     */
    public function empleados(): HasMany
    {
        return $this->hasMany(Empleado::class, 'departamento_id');
    }
}
