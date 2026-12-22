<?php

namespace App\Models;

use App\Enums\TipoArticuloInventario;
use Database\Factories\ArticuloInventarioFactory;
use Illuminate\Database\Eloquent\Builder;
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
 * @property bool $controla_lotes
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
    protected $fillable = ['tipo', 'unidad_medida_id', 'stock_minimo', 'stock_maximo', 'permite_negativo', 'controla_lotes', 'activo'];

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
            'controla_lotes' => 'boolean',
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
     * @return HasMany<LoteInventario, $this>
     */
    public function lotes(): HasMany
    {
        return $this->hasMany(LoteInventario::class, 'articulo_inventario_id');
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

    /**
     * Nombre legible: nombre del material, o producto y variante. Requiere `material` y `variante.producto` cargados.
     */
    public function nombreVisible(): string
    {
        if ($this->material !== null) {
            return $this->material->nombre;
        }

        $variante = $this->variante;

        if ($variante === null) {
            return "Artículo #{$this->id}";
        }

        $producto = $variante->producto->nombre ?? 'Producto';

        return $variante->nombre !== null && $variante->nombre !== '' ? "{$producto} — {$variante->nombre}" : $producto;
    }

    /**
     * SKU del material o de la variante. Requiere `material` y `variante` cargados.
     */
    public function skuVisible(): ?string
    {
        return $this->material->sku ?? $this->variante?->sku;
    }

    /**
     * Artículos con un material o una variante vigente (no eliminados).
     *
     * @param  Builder<ArticuloInventario>  $query
     * @return Builder<ArticuloInventario>
     */
    public function scopeVigentes(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereHas('material')->orWhereHas('variante'));
    }

    /**
     * Búsqueda por nombre o SKU del material, de la variante o de su producto.
     *
     * @param  Builder<ArticuloInventario>  $query
     * @return Builder<ArticuloInventario>
     */
    public function scopeBuscar(Builder $query, string $texto): Builder
    {
        $patron = "%{$texto}%";

        return $query->where(fn (Builder $q) => $q
            ->whereHas('material', fn (Builder $m) => $m->where('nombre', 'like', $patron)->orWhere('sku', 'like', $patron))
            ->orWhereHas('variante', fn (Builder $v) => $v
                ->where('sku', 'like', $patron)
                ->orWhere('nombre', 'like', $patron)
                ->orWhereHas('producto', fn (Builder $p) => $p->where('nombre', 'like', $patron))));
    }

    /**
     * Artículos con mínimo definido cuya existencia total (todos los almacenes) está por debajo de él.
     *
     * @param  Builder<ArticuloInventario>  $query
     * @return Builder<ArticuloInventario>
     */
    public function scopeBajoMinimo(Builder $query): Builder
    {
        return $query->whereNotNull('stock_minimo')->whereRaw(
            '(select coalesce(sum(e.cantidad), 0) from existencias e where e.articulo_inventario_id = articulos_inventario.id) < articulos_inventario.stock_minimo',
        );
    }
}
