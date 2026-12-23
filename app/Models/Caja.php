<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\CajaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Caja del punto de venta: cuenta de efectivo propia (su saldo es el efectivo del cajón), almacén de descarga y
 * cuentas opcionales para tarjeta (terminal externa) y transferencia.
 *
 * @property int $id
 * @property string $nombre
 * @property string $clave
 * @property int $almacen_id
 * @property int $cuenta_efectivo_id
 * @property int|null $cuenta_tarjeta_id
 * @property int|null $cuenta_transferencia_id
 * @property bool $activa
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Caja extends Model
{
    /** @use HasFactory<CajaFactory> */
    use Auditable, HasFactory;

    protected $table = 'cajas';

    protected string $moduloAuditoria = 'punto_venta';

    /**
     * @var list<string>
     */
    protected $fillable = ['nombre', 'clave', 'almacen_id', 'cuenta_efectivo_id', 'cuenta_tarjeta_id', 'cuenta_transferencia_id', 'activa'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'almacen_id' => 'integer',
            'cuenta_efectivo_id' => 'integer',
            'cuenta_tarjeta_id' => 'integer',
            'cuenta_transferencia_id' => 'integer',
            'activa' => 'boolean',
            'creado_por' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Almacen, $this>
     */
    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id');
    }

    /**
     * @return BelongsTo<CuentaFinanciera, $this>
     */
    public function cuentaEfectivo(): BelongsTo
    {
        return $this->belongsTo(CuentaFinanciera::class, 'cuenta_efectivo_id');
    }

    /**
     * @return BelongsTo<CuentaFinanciera, $this>
     */
    public function cuentaTarjeta(): BelongsTo
    {
        return $this->belongsTo(CuentaFinanciera::class, 'cuenta_tarjeta_id');
    }

    /**
     * @return BelongsTo<CuentaFinanciera, $this>
     */
    public function cuentaTransferencia(): BelongsTo
    {
        return $this->belongsTo(CuentaFinanciera::class, 'cuenta_transferencia_id');
    }

    /**
     * @return HasMany<SesionCaja, $this>
     */
    public function sesiones(): HasMany
    {
        return $this->hasMany(SesionCaja::class, 'caja_id');
    }

    /**
     * @return HasOne<SesionCaja, $this>
     */
    public function sesionAbierta(): HasOne
    {
        return $this->hasOne(SesionCaja::class, 'caja_abierta_id');
    }
}
