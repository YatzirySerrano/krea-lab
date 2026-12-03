<?php

namespace App\Models;

use App\Enums\TipoArticuloInventario;
use Database\Factories\ArticuloInventarioFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Artículo con existencias (material o variante de producto). `costo_promedio` solo lo modifica el servicio de inventario.
 *
 * @property int $id
 * @property TipoArticuloInventario $tipo
 * @property int $unidad_medida_id
 * @property string $costo_promedio
 * @property string|null $stock_minimo
 * @property string|null $stock_maximo
 * @property bool $permite_negativo
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ArticuloInventario extends Model
{
    /** @use HasFactory<ArticuloInventarioFactory> */
    use HasFactory;

    protected $table = 'articulos_inventario';

    /**
     * @var list<string>
     */
    protected $fillable = ['tipo', 'unidad_medida_id', 'stock_minimo', 'stock_maximo', 'permite_negativo', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoArticuloInventario::class,
            'costo_promedio' => 'decimal:6',
            'stock_minimo' => 'decimal:4',
            'stock_maximo' => 'decimal:4',
            'permite_negativo' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<UnidadMedida, $this>
     */
    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_medida_id');
    }

    /**
     * @return HasOne<Material, $this>
     */
    public function material(): HasOne
    {
        return $this->hasOne(Material::class, 'articulo_inventario_id');
    }

    /**
     * @return HasOne<VarianteProducto, $this>
     */
    public function variante(): HasOne
    {
        return $this->hasOne(VarianteProducto::class, 'articulo_inventario_id');
    }

    /**
     * @return HasMany<Existencia, $this>
     */
    public function existencias(): HasMany
    {
        return $this->hasMany(Existencia::class, 'articulo_inventario_id');
    }

    /**
     * @return HasMany<MovimientoInventario, $this>
     */
    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'articulo_inventario_id');
    }

    /**
     * @return BelongsToMany<Proveedor, $this>
     */
    public function proveedores(): BelongsToMany
    {
        return $this->belongsToMany(Proveedor::class, 'articulo_proveedor')->withPivot(['sku_proveedor', 'costo_referencia', 'dias_entrega', 'es_preferido'])->withTimestamps();
    }
}
