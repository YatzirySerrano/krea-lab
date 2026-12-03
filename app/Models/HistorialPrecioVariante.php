<?php

namespace App\Models;

use App\Models\Builders\ConsultaHistorialPrecios;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Registro histórico (solo inserción) de precio y costo estimado.
 *
 * @property int $id
 * @property int $variante_producto_id
 * @property int|null $precio_anterior_centavos
 * @property int $precio_nuevo_centavos
 * @property int|null $costo_estimado_anterior_centavos
 * @property int|null $costo_estimado_nuevo_centavos
 * @property int|null $usuario_id
 * @property string|null $motivo
 * @property Carbon $created_at
 */
class HistorialPrecioVariante extends Model
{
    public const UPDATED_AT = null;

    /**
     * @param  Builder  $query
     */
    public function newEloquentBuilder($query): ConsultaHistorialPrecios
    {
        return new ConsultaHistorialPrecios($query);
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Registro inmutable: registra un movimiento compensatorio.'));
        static::deleting(fn (): never => throw new LogicException('Registro inmutable: no se puede eliminar.'));
    }

    protected $table = 'historial_precios_variante';

    /**
     * @var list<string>
     */
    protected $fillable = ['variante_producto_id', 'precio_anterior_centavos', 'precio_nuevo_centavos', 'costo_estimado_anterior_centavos', 'costo_estimado_nuevo_centavos', 'usuario_id', 'motivo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'precio_anterior_centavos' => 'integer',
            'precio_nuevo_centavos' => 'integer',
            'costo_estimado_anterior_centavos' => 'integer',
            'costo_estimado_nuevo_centavos' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<VarianteProducto, $this>
     */
    public function variante(): BelongsTo
    {
        return $this->belongsTo(VarianteProducto::class, 'variante_producto_id');
    }
}
