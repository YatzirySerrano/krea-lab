<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Línea de la hoja de conteo: existencia teórica congelada, cantidad contada y diferencia (contada − teórica).
 *
 * @property int $id
 * @property int $conteo_fisico_id
 * @property int $articulo_inventario_id
 * @property int|null $ubicacion_almacen_id
 * @property int|null $lote_inventario_id
 * @property string $cantidad_teorica
 * @property string|null $cantidad_contada
 * @property string|null $diferencia
 * @property int|null $movimiento_inventario_id
 * @property string|null $notas
 * @property int|null $contada_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LineaConteoFisico extends Model
{
    protected $table = 'lineas_conteo_fisico';

    /**
     * @var list<string>
     */
    protected $fillable = ['conteo_fisico_id', 'articulo_inventario_id', 'ubicacion_almacen_id', 'lote_inventario_id', 'cantidad_teorica', 'cantidad_contada', 'diferencia', 'notas', 'contada_por'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cantidad_teorica' => 'decimal:4',
            'cantidad_contada' => 'decimal:4',
            'diferencia' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<ConteoFisico, $this>
     */
    public function conteo(): BelongsTo
    {
        return $this->belongsTo(ConteoFisico::class, 'conteo_fisico_id');
    }

    /**
     * @return BelongsTo<ArticuloInventario, $this>
     */
    public function articulo(): BelongsTo
    {
        return $this->belongsTo(ArticuloInventario::class, 'articulo_inventario_id');
    }

    /**
     * @return BelongsTo<UbicacionAlmacen, $this>
     */
    public function ubicacion(): BelongsTo
    {
        return $this->belongsTo(UbicacionAlmacen::class, 'ubicacion_almacen_id');
    }

    /**
     * @return BelongsTo<LoteInventario, $this>
     */
    public function lote(): BelongsTo
    {
        return $this->belongsTo(LoteInventario::class, 'lote_inventario_id');
    }

    /**
     * @return BelongsTo<MovimientoInventario, $this>
     */
    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoInventario::class, 'movimiento_inventario_id');
    }
}
