<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\CategoriaProductoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Categoría o subcategoría de productos.
 *
 * @property int $id
 * @property int|null $categoria_padre_id
 * @property string $nombre
 * @property string $slug
 * @property string|null $descripcion
 * @property string|null $imagen_ruta
 * @property int $orden
 * @property bool $visible
 * @property string|null $seo_titulo
 * @property string|null $seo_descripcion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class CategoriaProducto extends Model
{
    /** @use HasFactory<CategoriaProductoFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'categorias_productos';

    protected string $moduloAuditoria = 'catalogo';

    /**
     * @var list<string>
     */
    protected $fillable = ['categoria_padre_id', 'nombre', 'slug', 'descripcion', 'imagen_ruta', 'orden', 'visible', 'seo_titulo', 'seo_descripcion'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'visible' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<CategoriaProducto, $this>
     */
    public function padre(): BelongsTo
    {
        return $this->belongsTo(CategoriaProducto::class, 'categoria_padre_id');
    }

    /**
     * @return HasMany<CategoriaProducto, $this>
     */
    public function hijas(): HasMany
    {
        return $this->hasMany(CategoriaProducto::class, 'categoria_padre_id');
    }

    /**
     * @return HasMany<Producto, $this>
     */
    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class, 'categoria_producto_id');
    }
}
