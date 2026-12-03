<?php

namespace App\Models;

use App\Enums\TipoMultimedia;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Fotografía o video de un producto.
 *
 * @property int $id
 * @property int $producto_id
 * @property int|null $variante_producto_id
 * @property TipoMultimedia $tipo
 * @property string|null $ruta
 * @property string|null $url_externa
 * @property string|null $texto_alternativo
 * @property int $orden
 * @property bool $es_principal
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MultimediaProducto extends Model
{
    use Auditable;

    protected $table = 'multimedia_producto';

    protected string $moduloAuditoria = 'catalogo';

    /**
     * @var list<string>
     */
    protected $fillable = ['producto_id', 'variante_producto_id', 'tipo', 'ruta', 'url_externa', 'texto_alternativo', 'orden', 'es_principal'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoMultimedia::class,
            'orden' => 'integer',
            'es_principal' => 'boolean',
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
     * @return BelongsTo<VarianteProducto, $this>
     */
    public function variante(): BelongsTo
    {
        return $this->belongsTo(VarianteProducto::class, 'variante_producto_id');
    }
}
