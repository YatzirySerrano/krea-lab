<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Cantidad recibida de una línea de orden.
 *
 * @property int $id
 * @property int $recepcion_compra_id
 * @property int $linea_orden_compra_id
 * @property string $cantidad
 * @property string $costo_unitario
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LineaRecepcionCompra extends Model
{
    protected $table = 'lineas_recepcion_compra';

    /**
     * @var list<string>
     */
    protected $fillable = ['recepcion_compra_id', 'linea_orden_compra_id', 'cantidad', 'costo_unitario'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:4',
            'costo_unitario' => 'decimal:6',
        ];
    }

    /**
     * @return BelongsTo<RecepcionCompra, $this>
     */
    public function recepcion(): BelongsTo
    {
        return $this->belongsTo(RecepcionCompra::class, 'recepcion_compra_id');
    }

    /**
     * @return BelongsTo<LineaOrdenCompra, $this>
     */
    public function lineaOrden(): BelongsTo
    {
        return $this->belongsTo(LineaOrdenCompra::class, 'linea_orden_compra_id');
    }

    /**
     * Historial de costos reales de compra (más reciente primero), con fecha y folios de recepción y orden,
     * proveedor y artículo. Filtra opcionalmente por proveedor y artículo de inventario.
     *
     * @param  Builder<LineaRecepcionCompra>  $query
     * @return Builder<LineaRecepcionCompra>
     */
    public function scopeHistorialCostos(Builder $query, ?int $proveedorId = null, ?int $articuloInventarioId = null): Builder
    {
        return $query
            ->join('lineas_orden_compra', 'lineas_orden_compra.id', '=', 'lineas_recepcion_compra.linea_orden_compra_id')
            ->join('recepciones_compra', 'recepciones_compra.id', '=', 'lineas_recepcion_compra.recepcion_compra_id')
            ->join('ordenes_compra', 'ordenes_compra.id', '=', 'recepciones_compra.orden_compra_id')
            ->join('proveedores', 'proveedores.id', '=', 'ordenes_compra.proveedor_id')
            ->when($proveedorId, fn (Builder $q, int $id) => $q->where('ordenes_compra.proveedor_id', $id))
            ->when($articuloInventarioId, fn (Builder $q, int $id) => $q->where('lineas_orden_compra.articulo_inventario_id', $id))
            ->select([
                'lineas_recepcion_compra.id',
                'lineas_recepcion_compra.cantidad',
                'lineas_recepcion_compra.costo_unitario',
                'lineas_orden_compra.articulo_inventario_id',
                'lineas_orden_compra.descripcion',
                'recepciones_compra.id as recepcion_id',
                'recepciones_compra.folio as recepcion_folio',
                'recepciones_compra.fecha',
                'ordenes_compra.id as orden_id',
                'ordenes_compra.folio as orden_folio',
                'proveedores.id as proveedor_id',
                'proveedores.nombre_comercial as proveedor_nombre',
            ])
            ->orderByDesc('recepciones_compra.fecha')
            ->orderByDesc('lineas_recepcion_compra.id');
    }
}
