<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Línea de carrito. `personalizacion` guarda la entrada del cliente (id de opción → respuesta); se revalida siempre.
 *
 * @property int $id
 * @property int $carrito_id
 * @property int $variante_producto_id
 * @property int $cantidad
 * @property array<int|string, mixed>|null $personalizacion
 * @property string $huella_personalizacion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LineaCarrito extends Model
{
    protected $table = 'lineas_carrito';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'carrito_id' => 'integer',
            'variante_producto_id' => 'integer',
            'cantidad' => 'integer',
            'personalizacion' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Carrito, $this>
     */
    public function carrito(): BelongsTo
    {
        return $this->belongsTo(Carrito::class, 'carrito_id');
    }

    /**
     * @return BelongsTo<VarianteProducto, $this>
     */
    public function variante(): BelongsTo
    {
        return $this->belongsTo(VarianteProducto::class, 'variante_producto_id');
    }
}
