<?php

namespace App\Models;

use App\Enums\ConceptoLinea;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Línea reconocida de una venta (lo entregado).
 *
 * @property int $id
 * @property int $venta_id
 * @property int|null $linea_pedido_id
 * @property int|null $variante_producto_id
 * @property ConceptoLinea $concepto
 * @property string $descripcion
 * @property string|null $sku
 * @property string $cantidad
 * @property int $precio_unitario_centavos
 * @property int|null $impuesto_id
 * @property string $tasa_impuesto
 * @property int $importe_bruto_centavos
 * @property int $descuento_centavos
 * @property int $subtotal_centavos
 * @property int $impuesto_centavos
 * @property int $total_centavos
 * @property int|null $costo_unitario_estimado_centavos
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LineaVenta extends Model
{
    use RegistroFinanciero;

    protected $table = 'lineas_venta';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'venta_id' => 'integer',
            'linea_pedido_id' => 'integer',
            'variante_producto_id' => 'integer',
            'concepto' => ConceptoLinea::class,
            'cantidad' => 'decimal:4',
            'precio_unitario_centavos' => 'integer',
            'impuesto_id' => 'integer',
            'tasa_impuesto' => 'decimal:6',
            'importe_bruto_centavos' => 'integer',
            'descuento_centavos' => 'integer',
            'subtotal_centavos' => 'integer',
            'impuesto_centavos' => 'integer',
            'total_centavos' => 'integer',
            'costo_unitario_estimado_centavos' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Venta, $this>
     */
    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }

    /**
     * @return BelongsTo<LineaPedido, $this>
     */
    public function lineaPedido(): BelongsTo
    {
        return $this->belongsTo(LineaPedido::class, 'linea_pedido_id');
    }

    /**
     * @return BelongsTo<VarianteProducto, $this>
     */
    public function variante(): BelongsTo
    {
        return $this->belongsTo(VarianteProducto::class, 'variante_producto_id');
    }

    /**
     * @return HasMany<LineaNotaCredito, $this>
     */
    public function lineasNotaCredito(): HasMany
    {
        return $this->hasMany(LineaNotaCredito::class, 'linea_venta_id');
    }
}
