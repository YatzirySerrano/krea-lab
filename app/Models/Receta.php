<?php

namespace App\Models;

use App\Enums\EstadoVersionReceta;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Receta de un producto o de una variante. Se desactiva, no se elimina.
 *
 * @property int $id
 * @property int $producto_id
 * @property int|null $variante_producto_id
 * @property string $nombre
 * @property bool $activo
 * @property int|null $creado_por
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Receta extends Model
{
    use Auditable;

    protected $table = 'recetas';

    protected string $moduloAuditoria = 'produccion';

    /**
     * @var list<string>
     */
    protected $fillable = ['producto_id', 'variante_producto_id', 'nombre', 'activo', 'creado_por'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /**
     * Receta vigente de una variante: la propia de la variante o, si no tiene, la general del producto.
     */
    public static function paraVariante(VarianteProducto $variante): ?self
    {
        return self::query()
            ->where('activo', true)
            ->where('producto_id', $variante->producto_id)
            ->where(fn ($q) => $q->where('variante_producto_id', $variante->id)->orWhereNull('variante_producto_id'))
            ->orderByRaw('CASE WHEN variante_producto_id IS NULL THEN 1 ELSE 0 END')
            ->first();
    }

    /**
     * @return BelongsTo<Producto, $this>
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    /**
     * @return BelongsTo<VarianteProducto, $this>
     */
    public function variante(): BelongsTo
    {
        return $this->belongsTo(VarianteProducto::class, 'variante_producto_id')->withTrashed();
    }

    /**
     * @return HasMany<VersionReceta, $this>
     */
    public function versiones(): HasMany
    {
        return $this->hasMany(VersionReceta::class, 'receta_id');
    }

    /**
     * @return HasOne<VersionReceta, $this>
     */
    public function versionActiva(): HasOne
    {
        return $this->hasOne(VersionReceta::class, 'receta_id')->where('estado', EstadoVersionReceta::Activa->value);
    }
}
