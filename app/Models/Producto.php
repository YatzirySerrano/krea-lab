<?php

namespace App\Models;

use App\Enums\EstadoProducto;
use App\Enums\TipoProducto;
use App\Models\Concerns\Auditable;
use Database\Factories\ProductoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Producto comercial. Precio, SKU y existencias viven en sus variantes.
 *
 * @property int $id
 * @property int|null $categoria_producto_id
 * @property int|null $impuesto_id
 * @property string $nombre
 * @property string $slug
 * @property TipoProducto $tipo
 * @property EstadoProducto $estado
 * @property string|null $descripcion_corta
 * @property string|null $descripcion
 * @property string|null $instrucciones_cuidado
 * @property string|null $condiciones_envio
 * @property bool $precio_incluye_impuestos
 * @property int|null $dias_fabricacion
 * @property bool $requiere_aprobacion_diseno
 * @property bool $destacado
 * @property int $orden
 * @property string|null $seo_titulo
 * @property string|null $seo_descripcion
 * @property Carbon|null $publicado_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Producto extends Model
{
    /** @use HasFactory<ProductoFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'productos';

    protected string $moduloAuditoria = 'catalogo';

    /**
     * @var list<string>
     */
    protected $fillable = ['categoria_producto_id', 'impuesto_id', 'nombre', 'slug', 'tipo', 'estado', 'descripcion_corta', 'descripcion', 'instrucciones_cuidado', 'condiciones_envio', 'precio_incluye_impuestos', 'dias_fabricacion', 'requiere_aprobacion_diseno', 'destacado', 'orden', 'seo_titulo', 'seo_descripcion', 'publicado_en'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoProducto::class,
            'estado' => EstadoProducto::class,
            'precio_incluye_impuestos' => 'boolean',
            'dias_fabricacion' => 'integer',
            'requiere_aprobacion_diseno' => 'boolean',
            'destacado' => 'boolean',
            'orden' => 'integer',
            'publicado_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CategoriaProducto, $this>
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaProducto::class, 'categoria_producto_id');
    }

    /**
     * @return BelongsTo<Impuesto, $this>
     */
    public function impuesto(): BelongsTo
    {
        return $this->belongsTo(Impuesto::class, 'impuesto_id');
    }

    /**
     * @return HasMany<VarianteProducto, $this>
     */
    public function variantes(): HasMany
    {
        return $this->hasMany(VarianteProducto::class, 'producto_id');
    }

    /**
     * Componentes del paquete (solo productos tipo paquete).
     *
     * @return HasMany<ComponentePaquete, $this>
     */
    public function componentesPaquete(): HasMany
    {
        return $this->hasMany(ComponentePaquete::class, 'producto_id');
    }

    /**
     * @return HasMany<MultimediaProducto, $this>
     */
    public function multimedia(): HasMany
    {
        return $this->hasMany(MultimediaProducto::class, 'producto_id');
    }

    /**
     * @return HasMany<OpcionPersonalizacion, $this>
     */
    public function opcionesPersonalizacion(): HasMany
    {
        return $this->hasMany(OpcionPersonalizacion::class, 'producto_id');
    }

    /**
     * @return BelongsToMany<Coleccion, $this>
     */
    public function colecciones(): BelongsToMany
    {
        return $this->belongsToMany(Coleccion::class, 'producto_coleccion')->withPivot('orden');
    }

    /**
     * @return BelongsToMany<Atributo, $this>
     */
    public function atributos(): BelongsToMany
    {
        return $this->belongsToMany(Atributo::class, 'atributo_producto')->withPivot('orden');
    }
}
