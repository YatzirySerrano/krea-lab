<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\MaterialFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Material, insumo, empaque o refacción.
 *
 * @property int $id
 * @property int $articulo_inventario_id
 * @property int|null $categoria_material_id
 * @property string $nombre
 * @property string $sku
 * @property string|null $marca
 * @property string|null $color
 * @property string|null $descripcion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Material extends Model
{
    /** @use HasFactory<MaterialFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'materiales';

    protected string $moduloAuditoria = 'inventario';

    /**
     * @var list<string>
     */
    protected $fillable = ['articulo_inventario_id', 'categoria_material_id', 'nombre', 'sku', 'marca', 'color', 'descripcion'];

    /**
     * @return BelongsTo<ArticuloInventario, $this>
     */
    public function articulo(): BelongsTo
    {
        return $this->belongsTo(ArticuloInventario::class, 'articulo_inventario_id');
    }

    /**
     * @return BelongsTo<CategoriaMaterial, $this>
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaMaterial::class, 'categoria_material_id');
    }
}
