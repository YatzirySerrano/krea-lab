<?php

namespace App\Models;

use App\Enums\ConceptoLinea;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Línea del pedido con snapshot de nombre, SKU, precio, tasa y costo estimado.
 *
 * @property int $id
 * @property int $pedido_id
 * @property int|null $variante_producto_id
 * @property ConceptoLinea $concepto
 * @property string $descripcion
 * @property string|null $sku
 * @property string $cantidad
 * @property string $cantidad_entregada
 * @property int $precio_lista_centavos
 * @property bool $precio_incluye_impuestos
 * @property int $precio_unitario_centavos
 * @property int|null $impuesto_id
 * @property string $tasa_impuesto
 * @property int $descuento_linea_centavos
 * @property int $descuento_prorrateado_centavos
 * @property int $importe_bruto_centavos
 * @property int $descuento_centavos
 * @property int $subtotal_centavos
 * @property int $impuesto_centavos
 * @property int $total_centavos
 * @property int|null $costo_unitario_estimado_centavos
 * @property int $cargo_personalizacion_centavos
 * @property array<string, mixed>|null $personalizacion
 * @property int $orden
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LineaPedido extends Model
{
    protected $table = 'lineas_pedido';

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
            'pedido_id' => 'integer',
            'variante_producto_id' => 'integer',
            'concepto' => ConceptoLinea::class,
            'cantidad' => 'decimal:4',
            'cantidad_entregada' => 'decimal:4',
            'precio_lista_centavos' => 'integer',
            'precio_incluye_impuestos' => 'boolean',
            'precio_unitario_centavos' => 'integer',
            'impuesto_id' => 'integer',
            'tasa_impuesto' => 'decimal:6',
            'descuento_linea_centavos' => 'integer',
            'descuento_prorrateado_centavos' => 'integer',
            'importe_bruto_centavos' => 'integer',
            'descuento_centavos' => 'integer',
            'subtotal_centavos' => 'integer',
            'impuesto_centavos' => 'integer',
            'total_centavos' => 'integer',
            'costo_unitario_estimado_centavos' => 'integer',
            'cargo_personalizacion_centavos' => 'integer',
            'personalizacion' => 'array',
            'orden' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_id');
    }

    /**
     * @return BelongsTo<VarianteProducto, $this>
     */
    public function variante(): BelongsTo
    {
        return $this->belongsTo(VarianteProducto::class, 'variante_producto_id');
    }

    /**
     * @return BelongsTo<Impuesto, $this>
     */
    public function impuesto(): BelongsTo
    {
        return $this->belongsTo(Impuesto::class, 'impuesto_id');
    }

    /**
     * @return HasMany<LineaVenta, $this>
     */
    public function lineasVenta(): HasMany
    {
        return $this->hasMany(LineaVenta::class, 'linea_pedido_id');
    }

    /**
     * @return HasMany<OrdenProduccion, $this>
     */
    public function ordenesProduccion(): HasMany
    {
        return $this->hasMany(OrdenProduccion::class, 'linea_pedido_id')->orderBy('numero_division');
    }
}
