<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Línea de orden de compra.
 *
 * @property int $id
 * @property int $orden_compra_id
 * @property int $articulo_inventario_id
 * @property string $descripcion
 * @property string $cantidad
 * @property string $cantidad_recibida
 * @property string $costo_unitario
 * @property int|null $impuesto_id
 * @property string $tasa_impuesto
 * @property int $subtotal_centavos
 * @property int $impuestos_centavos
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LineaOrdenCompra extends Model
{
    protected $table = 'lineas_orden_compra';

    /**
     * @var list<string>
     */
    protected $fillable = ['orden_compra_id', 'articulo_inventario_id', 'descripcion', 'cantidad', 'costo_unitario', 'impuesto_id', 'tasa_impuesto', 'subtotal_centavos', 'impuestos_centavos'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:4',
            'cantidad_recibida' => 'decimal:4',
            'costo_unitario' => 'decimal:6',
            'tasa_impuesto' => 'decimal:6',
            'subtotal_centavos' => 'integer',
            'impuestos_centavos' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<OrdenCompra, $this>
     */
    public function ordenCompra(): BelongsTo
    {
        return $this->belongsTo(OrdenCompra::class, 'orden_compra_id');
    }

    /**
     * @return BelongsTo<ArticuloInventario, $this>
     */
    public function articulo(): BelongsTo
    {
        return $this->belongsTo(ArticuloInventario::class, 'articulo_inventario_id');
    }
}
