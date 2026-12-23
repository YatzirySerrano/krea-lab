<?php

namespace App\Models;

use App\Enums\MetodoPago;
use App\Enums\TipoPagoMostrador;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Datos de mostrador de un cobro o reembolso de la sesión (efectivo recibido, cambio, referencia). El dinero vive
 * en `pagos`. Solo inserción.
 *
 * @property int $id
 * @property int $sesion_caja_id
 * @property int $venta_sesion_caja_id
 * @property int $pago_id
 * @property TipoPagoMostrador $tipo
 * @property MetodoPago $metodo
 * @property int $monto_centavos
 * @property int|null $efectivo_recibido_centavos
 * @property int $cambio_centavos
 * @property string|null $referencia
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PagoSesionCaja extends Model
{
    use RegistroFinanciero;

    protected $table = 'pagos_sesion_caja';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sesion_caja_id' => 'integer',
            'venta_sesion_caja_id' => 'integer',
            'pago_id' => 'integer',
            'tipo' => TipoPagoMostrador::class,
            'metodo' => MetodoPago::class,
            'monto_centavos' => 'integer',
            'efectivo_recibido_centavos' => 'integer',
            'cambio_centavos' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Pago, $this>
     */
    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'pago_id');
    }

    /**
     * @return BelongsTo<VentaSesionCaja, $this>
     */
    public function ventaSesion(): BelongsTo
    {
        return $this->belongsTo(VentaSesionCaja::class, 'venta_sesion_caja_id');
    }
}
