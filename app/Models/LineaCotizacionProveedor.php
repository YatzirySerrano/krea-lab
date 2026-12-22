<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Precio ofertado por línea, en centavos por unidad (DECIMAL 18,6), con la tasa de impuesto copiada.
 *
 * @property int $id
 * @property int $cotizacion_proveedor_id
 * @property int|null $linea_solicitud_compra_id
 * @property int $articulo_inventario_id
 * @property string $descripcion
 * @property string $cantidad
 * @property string $costo_unitario
 * @property int|null $impuesto_id
 * @property string $tasa_impuesto
 * @property int $subtotal_centavos
 * @property int $impuestos_centavos
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LineaCotizacionProveedor extends Model
{
    protected $table = 'lineas_cotizacion_proveedor';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'cotizacion_proveedor_id', 'linea_solicitud_compra_id', 'articulo_inventario_id', 'descripcion', 'cantidad',
        'costo_unitario', 'impuesto_id', 'tasa_impuesto', 'subtotal_centavos', 'impuestos_centavos',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:4',
            'costo_unitario' => 'decimal:6',
            'tasa_impuesto' => 'decimal:6',
            'subtotal_centavos' => 'integer',
            'impuestos_centavos' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CotizacionProveedor, $this>
     */
    public function cotizacion(): BelongsTo
    {
        return $this->belongsTo(CotizacionProveedor::class, 'cotizacion_proveedor_id');
    }

    /**
     * @return BelongsTo<ArticuloInventario, $this>
     */
    public function articulo(): BelongsTo
    {
        return $this->belongsTo(ArticuloInventario::class, 'articulo_inventario_id');
    }

    /**
     * @return BelongsTo<LineaSolicitudCompra, $this>
     */
    public function lineaSolicitud(): BelongsTo
    {
        return $this->belongsTo(LineaSolicitudCompra::class, 'linea_solicitud_compra_id');
    }
}
