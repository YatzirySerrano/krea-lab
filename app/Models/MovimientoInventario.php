<?php

namespace App\Models;

use App\Enums\TipoMovimientoInventario;
use App\Models\Builders\ConsultaMovimientosInventario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Movimiento de inventario inmutable (fuente auditable de existencias).
 *
 * @property int $id
 * @property int $articulo_inventario_id
 * @property int $almacen_id
 * @property int|null $ubicacion_almacen_id
 * @property int|null $lote_inventario_id
 * @property TipoMovimientoInventario $tipo
 * @property string $cantidad
 * @property string $costo_unitario
 * @property int $costo_total_centavos
 * @property string $saldo_resultante
 * @property string $costo_promedio_resultante
 * @property string|null $origen_type
 * @property int|null $origen_id
 * @property string|null $grupo
 * @property string|null $clave_idempotencia
 * @property string|null $motivo
 * @property int|null $usuario_id
 * @property int|null $periodo_financiero_id
 * @property Carbon $created_at
 */
class MovimientoInventario extends Model
{
    public const UPDATED_AT = null;

    /**
     * @param  Builder  $query
     */
    public function newEloquentBuilder($query): ConsultaMovimientosInventario
    {
        return new ConsultaMovimientosInventario($query);
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Registro inmutable: registra un movimiento compensatorio.'));
        static::deleting(fn (): never => throw new LogicException('Registro inmutable: no se puede eliminar.'));
    }

    protected $table = 'movimientos_inventario';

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
            'tipo' => TipoMovimientoInventario::class,
            'cantidad' => 'decimal:4',
            'costo_unitario' => 'decimal:6',
            'costo_total_centavos' => 'integer',
            'saldo_resultante' => 'decimal:4',
            'costo_promedio_resultante' => 'decimal:6',
            'created_at' => 'datetime',
        ];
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
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function origen(): MorphTo
    {
        return $this->morphTo();
    }
}
