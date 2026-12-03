<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Clasificación configurable de materiales.
 *
 * @property int $id
 * @property string $nombre
 * @property string|null $descripcion
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CategoriaMaterial extends Model
{
    use Auditable;

    protected $table = 'categorias_materiales';

    protected string $moduloAuditoria = 'configuracion';

    /**
     * @var list<string>
     */
    protected $fillable = ['nombre', 'descripcion', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Material, $this>
     */
    public function materiales(): HasMany
    {
        return $this->hasMany(Material::class, 'categoria_material_id');
    }
}
