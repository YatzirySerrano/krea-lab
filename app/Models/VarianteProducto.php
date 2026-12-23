<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\VarianteProductoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Variante vendible con precio en centavos.
 *
 * @property int $id
 * @property int $producto_id
 * @property int|null $articulo_inventario_id
 * @property string $sku
 * @property string|null $codigo_barras
 * @property string|null $nombre
 * @property int $precio_centavos
 * @property int|null $precio_comparacion_centavos
 * @property int|null $costo_estimado_centavos
 * @property string|null $peso_gramos
 * @property string|null $largo_mm
 * @property string|null $ancho_mm
 * @property string|null $alto_mm
 * @property bool $es_predeterminada
 * @property bool $activo
 * @property int $orden
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class VarianteProducto extends Model
{
    /** @use HasFactory<VarianteProductoFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'variantes_producto';

    /**
     * Conserva el histórico de precio y costo estimado: los documentos comerciales guardan su propia copia,
     * y este historial permite consultar la evolución sin depender de la auditoría.
     */
    protected static function booted(): void
    {
        static::created(function (VarianteProducto $variante): void {
            $variante->registrarHistorialPrecio(null, null);
        });

        static::updated(function (VarianteProducto $variante): void {
            if ($variante->wasChanged(['precio_centavos', 'costo_estimado_centavos'])) {
                $anterior = $variante->getPrevious();
                $variante->registrarHistorialPrecio(
                    isset($anterior['precio_centavos']) ? (int) $anterior['precio_centavos'] : $variante->precio_centavos,
                    array_key_exists('costo_estimado_centavos', $anterior) ? ($anterior['costo_estimado_centavos'] === null ? null : (int) $anterior['costo_estimado_centavos']) : $variante->costo_estimado_centavos,
                );
            }
        });
    }

    private function registrarHistorialPrecio(?int $precioAnterior, ?int $costoAnterior): void
    {
        HistorialPrecioVariante::query()->create([
            'variante_producto_id' => $this->id,
            'precio_anterior_centavos' => $precioAnterior,
            'precio_nuevo_centavos' => $this->precio_centavos,
            'costo_estimado_anterior_centavos' => $costoAnterior,
            'costo_estimado_nuevo_centavos' => $this->costo_estimado_centavos,
            'usuario_id' => Auth::id(),
        ]);
    }

    protected string $moduloAuditoria = 'catalogo';

    /**
     * @var list<string>
     */
    protected $fillable = ['producto_id', 'articulo_inventario_id', 'sku', 'codigo_barras', 'nombre', 'precio_centavos', 'precio_comparacion_centavos', 'costo_estimado_centavos', 'peso_gramos', 'largo_mm', 'ancho_mm', 'alto_mm', 'es_predeterminada', 'activo', 'orden'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'precio_centavos' => 'integer',
            'precio_comparacion_centavos' => 'integer',
            'costo_estimado_centavos' => 'integer',
            'peso_gramos' => 'decimal:2',
            'largo_mm' => 'decimal:2',
            'ancho_mm' => 'decimal:2',
            'alto_mm' => 'decimal:2',
            'es_predeterminada' => 'boolean',
            'activo' => 'boolean',
            'orden' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Producto, $this>
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }

    /**
     * @return BelongsTo<ArticuloInventario, $this>
     */
    public function articulo(): BelongsTo
    {
        return $this->belongsTo(ArticuloInventario::class, 'articulo_inventario_id');
    }

    /**
     * @return BelongsToMany<ValorAtributo, $this>
     */
    public function valoresAtributo(): BelongsToMany
    {
        return $this->belongsToMany(ValorAtributo::class, 'valor_atributo_variante');
    }

    /**
     * @return HasMany<HistorialPrecioVariante, $this>
     */
    public function historialPrecios(): HasMany
    {
        return $this->hasMany(HistorialPrecioVariante::class, 'variante_producto_id');
    }
}
