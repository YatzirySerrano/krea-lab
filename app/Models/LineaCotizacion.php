<?php

namespace App\Models;

use App\Enums\ConceptoLinea;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Línea calculada de una versión de cotización (mismas columnas de importe que `lineas_pedido`).
 *
 * @property int $id
 * @property int $cotizacion_id
 * @property int $orden
 * @property int|null $variante_producto_id
 * @property ConceptoLinea $concepto
 * @property string $descripcion
 * @property string|null $sku
 * @property string $cantidad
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
 * @property int $cargo_personalizacion_centavos
 * @property array<string, mixed>|null $personalizacion
 * @property array<int|string, mixed>|null $respuestas_personalizacion
 * @property int|null $costo_estandar_centavos
 * @property string|null $fuente_costo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LineaCotizacion extends Model
{
    protected $table = 'lineas_cotizacion';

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
            'cotizacion_id' => 'integer',
            'orden' => 'integer',
            'variante_producto_id' => 'integer',
            'concepto' => ConceptoLinea::class,
            'cantidad' => 'decimal:4',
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
            'cargo_personalizacion_centavos' => 'integer',
            'personalizacion' => 'array',
            'respuestas_personalizacion' => 'array',
            'costo_estandar_centavos' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Cotizacion, $this>
     */
    public function cotizacion(): BelongsTo
    {
        return $this->belongsTo(Cotizacion::class, 'cotizacion_id');
    }

    /**
     * @return BelongsTo<VarianteProducto, $this>
     */
    public function variante(): BelongsTo
    {
        return $this->belongsTo(VarianteProducto::class, 'variante_producto_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Impuesto, $this>
     */
    public function impuesto(): BelongsTo
    {
        return $this->belongsTo(Impuesto::class, 'impuesto_id');
    }
}
