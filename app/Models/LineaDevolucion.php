<?php

namespace App\Models;

use App\Enums\CondicionDevolucion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Cantidad devuelta de una línea de venta y resultado de su inspección.
 *
 * @property int $id
 * @property int $devolucion_id
 * @property int $linea_venta_id
 * @property string $cantidad
 * @property bool $es_personalizado
 * @property string|null $cantidad_recibida
 * @property CondicionDevolucion|null $condicion
 * @property string|null $notas_inspeccion
 * @property int|null $movimiento_reposicion_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LineaDevolucion extends Model
{
    protected $table = 'lineas_devolucion';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        static::deleting(fn (): never => throw new LogicException('Las líneas de devolución no se eliminan.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'devolucion_id' => 'integer',
            'linea_venta_id' => 'integer',
            'cantidad' => 'decimal:4',
            'es_personalizado' => 'boolean',
            'cantidad_recibida' => 'decimal:4',
            'condicion' => CondicionDevolucion::class,
            'movimiento_reposicion_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Devolucion, $this>
     */
    public function devolucion(): BelongsTo
    {
        return $this->belongsTo(Devolucion::class, 'devolucion_id');
    }

    /**
     * @return BelongsTo<LineaVenta, $this>
     */
    public function lineaVenta(): BelongsTo
    {
        return $this->belongsTo(LineaVenta::class, 'linea_venta_id');
    }

    /**
     * @return BelongsTo<MovimientoInventario, $this>
     */
    public function movimientoReposicion(): BelongsTo
    {
        return $this->belongsTo(MovimientoInventario::class, 'movimiento_reposicion_id');
    }
}
