<?php

namespace App\Models;

use App\Enums\EstadoUsoPromocion;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Uso de un cupón en una venta de mostrador o en un pedido de la tienda en línea. Solo cambia el estado
 * (`reservado` → `aplicado` → `revertido`).
 *
 * @property int $id
 * @property int $cupon_id
 * @property int $promocion_id
 * @property int|null $venta_id
 * @property int|null $pedido_id
 * @property int|null $cliente_id
 * @property int $descuento_centavos
 * @property EstadoUsoPromocion $estado
 * @property string $clave_idempotencia
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UsoCupon extends Model
{
    use RegistroFinanciero;

    protected $table = 'usos_cupon';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return ['estado'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cupon_id' => 'integer',
            'promocion_id' => 'integer',
            'venta_id' => 'integer',
            'pedido_id' => 'integer',
            'cliente_id' => 'integer',
            'descuento_centavos' => 'integer',
            'estado' => EstadoUsoPromocion::class,
        ];
    }

    /**
     * @return BelongsTo<Cupon, $this>
     */
    public function cupon(): BelongsTo
    {
        return $this->belongsTo(Cupon::class, 'cupon_id');
    }
}
