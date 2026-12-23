<?php

namespace App\Models;

use App\Enums\TipoComponenteReceta;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Consumo de un componente en una OP. Lo mantienen las Actions de producción a partir de los movimientos de
 * inventario (fuente de verdad); nunca se elimina.
 *
 * @property int $id
 * @property int $orden_produccion_id
 * @property int $componente_receta_id
 * @property int $articulo_inventario_id
 * @property TipoComponenteReceta $tipo
 * @property string $cantidad_estimada
 * @property string|null $cantidad_real
 * @property string $cantidad_recuperada
 * @property string|null $costo_estimado_unitario_centavos
 * @property string|null $costo_unitario_centavos
 * @property int $costo_total_centavos
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class ConsumoOrdenProduccion extends Model
{
    protected $table = 'consumos_orden_produccion';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw new LogicException('Un consumo de producción no se elimina.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoComponenteReceta::class,
            'cantidad_estimada' => 'decimal:4',
            'cantidad_real' => 'decimal:4',
            'cantidad_recuperada' => 'decimal:4',
            'costo_estimado_unitario_centavos' => 'decimal:6',
            'costo_unitario_centavos' => 'decimal:6',
            'costo_total_centavos' => 'integer',
        ];
    }

    /**
     * Cantidad efectivamente consumida: la real si ya se capturó, si no la estimada.
     */
    public function cantidadConsumida(): string
    {
        return $this->cantidad_real ?? $this->cantidad_estimada;
    }

    /**
     * @return BelongsTo<OrdenProduccion, $this>
     */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(OrdenProduccion::class, 'orden_produccion_id');
    }

    /**
     * @return BelongsTo<ComponenteReceta, $this>
     */
    public function componente(): BelongsTo
    {
        return $this->belongsTo(ComponenteReceta::class, 'componente_receta_id');
    }

    /**
     * @return BelongsTo<ArticuloInventario, $this>
     */
    public function articulo(): BelongsTo
    {
        return $this->belongsTo(ArticuloInventario::class, 'articulo_inventario_id');
    }
}
