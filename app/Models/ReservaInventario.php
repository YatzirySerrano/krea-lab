<?php

namespace App\Models;

use App\Enums\EstadoReservaInventario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Reserva de inventario de un pedido o de una orden de producción liberada (exactamente uno de los dos). Solo la
 * escribe `ServicioInventario` (junto con `cantidad_reservada`).
 *
 * @property int $id
 * @property int $existencia_id
 * @property int $articulo_inventario_id
 * @property int $almacen_id
 * @property int|null $pedido_id
 * @property int|null $orden_produccion_id
 * @property int|null $linea_pedido_id
 * @property string $cantidad
 * @property EstadoReservaInventario $estado
 * @property Carbon|null $vence_en
 * @property Carbon|null $finalizada_en
 * @property string|null $motivo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ReservaInventario extends Model
{
    protected $table = 'reservas_inventario';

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
            'existencia_id' => 'integer',
            'articulo_inventario_id' => 'integer',
            'almacen_id' => 'integer',
            'pedido_id' => 'integer',
            'orden_produccion_id' => 'integer',
            'linea_pedido_id' => 'integer',
            'cantidad' => 'decimal:4',
            'estado' => EstadoReservaInventario::class,
            'vence_en' => 'datetime',
            'finalizada_en' => 'datetime',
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
     * @return BelongsTo<OrdenProduccion, $this>
     */
    public function ordenProduccion(): BelongsTo
    {
        return $this->belongsTo(OrdenProduccion::class, 'orden_produccion_id');
    }

    /**
     * @return BelongsTo<ArticuloInventario, $this>
     */
    public function articulo(): BelongsTo
    {
        return $this->belongsTo(ArticuloInventario::class, 'articulo_inventario_id');
    }

    /**
     * @return BelongsTo<Almacen, $this>
     */
    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id');
    }

    /**
     * @return BelongsTo<Existencia, $this>
     */
    public function existencia(): BelongsTo
    {
        return $this->belongsTo(Existencia::class, 'existencia_id');
    }
}
