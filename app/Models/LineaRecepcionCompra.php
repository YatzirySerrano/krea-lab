<?php

namespace App\Models;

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
}
