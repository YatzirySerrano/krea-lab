<?php

namespace App\Models;

use App\Enums\EstadoVentaMostrador;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Venta de mostrador ligada a su sesión de caja (ticket). Se cancela por reversa; nunca se borra.
 *
 * @property int $id
 * @property int $sesion_caja_id
 * @property int $venta_id
 * @property EstadoVentaMostrador $estado
 * @property int $descuento_promociones_centavos
 * @property int $descuento_manual_centavos
 * @property string $clave_idempotencia
 * @property int|null $nota_credito_id
 * @property string|null $motivo_cancelacion
 * @property int|null $cancelada_por
 * @property Carbon|null $cancelada_en
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class VentaSesionCaja extends Model
{
    use RegistroFinanciero;

    protected $table = 'ventas_sesion_caja';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return ['estado', 'nota_credito_id', 'motivo_cancelacion', 'cancelada_por', 'cancelada_en'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sesion_caja_id' => 'integer',
            'venta_id' => 'integer',
            'estado' => EstadoVentaMostrador::class,
            'descuento_promociones_centavos' => 'integer',
            'descuento_manual_centavos' => 'integer',
            'nota_credito_id' => 'integer',
            'cancelada_por' => 'integer',
            'cancelada_en' => 'datetime',
            'creado_por' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<SesionCaja, $this>
     */
    public function sesion(): BelongsTo
    {
        return $this->belongsTo(SesionCaja::class, 'sesion_caja_id');
    }

    /**
     * @return BelongsTo<Venta, $this>
     */
    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }

    /**
     * @return BelongsTo<NotaCredito, $this>
     */
    public function notaCredito(): BelongsTo
    {
        return $this->belongsTo(NotaCredito::class, 'nota_credito_id');
    }

    /**
     * @return HasMany<PagoSesionCaja, $this>
     */
    public function pagos(): HasMany
    {
        return $this->hasMany(PagoSesionCaja::class, 'venta_sesion_caja_id');
    }

    /**
     * @return HasMany<AplicacionPromocion, $this>
     */
    public function promociones(): HasMany
    {
        return $this->hasMany(AplicacionPromocion::class, 'venta_id', 'venta_id');
    }
}
