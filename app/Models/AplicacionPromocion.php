<?php

namespace App\Models;

use App\Enums\EstadoUsoPromocion;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Parte del descuento de una línea de venta que proviene de una promoción (origen para análisis y conteo de usos).
 * El importe vive en la línea de venta. Solo cambia el estado.
 *
 * @property int $id
 * @property int $promocion_id
 * @property int|null $cupon_id
 * @property int $venta_id
 * @property int $linea_venta_id
 * @property int|null $cliente_id
 * @property int $descuento_centavos
 * @property EstadoUsoPromocion $estado
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AplicacionPromocion extends Model
{
    use RegistroFinanciero;

    protected $table = 'aplicaciones_promocion';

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
            'promocion_id' => 'integer',
            'cupon_id' => 'integer',
            'venta_id' => 'integer',
            'linea_venta_id' => 'integer',
            'cliente_id' => 'integer',
            'descuento_centavos' => 'integer',
            'estado' => EstadoUsoPromocion::class,
        ];
    }

    /**
     * @return BelongsTo<Promocion, $this>
     */
    public function promocion(): BelongsTo
    {
        return $this->belongsTo(Promocion::class, 'promocion_id');
    }
}
