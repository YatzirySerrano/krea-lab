<?php

namespace App\Models;

use App\Enums\TipoOpcionPersonalizacion;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Campo de personalización de un producto.
 *
 * @property int $id
 * @property int $producto_id
 * @property string $etiqueta
 * @property TipoOpcionPersonalizacion $tipo
 * @property bool $es_obligatoria
 * @property int|null $max_caracteres
 * @property int $costo_adicional_centavos
 * @property int $dias_adicionales
 * @property string|null $instrucciones
 * @property int $orden
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OpcionPersonalizacion extends Model
{
    use Auditable;

    protected $table = 'opciones_personalizacion';

    protected string $moduloAuditoria = 'catalogo';

    /**
     * @var list<string>
     */
    protected $fillable = ['producto_id', 'etiqueta', 'tipo', 'es_obligatoria', 'max_caracteres', 'costo_adicional_centavos', 'dias_adicionales', 'instrucciones', 'orden', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoOpcionPersonalizacion::class,
            'es_obligatoria' => 'boolean',
            'max_caracteres' => 'integer',
            'costo_adicional_centavos' => 'integer',
            'dias_adicionales' => 'integer',
            'orden' => 'integer',
            'activo' => 'boolean',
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
     * @return HasMany<ValorOpcionPersonalizacion, $this>
     */
    public function valores(): HasMany
    {
        return $this->hasMany(ValorOpcionPersonalizacion::class, 'opcion_personalizacion_id');
    }
}
