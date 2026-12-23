<?php

namespace App\Models;

use App\Enums\TipoMovimientoCaja;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Movimiento de efectivo de una sesión (entrada, salida, sobrante o faltante) respaldado por un hecho financiero.
 * Solo inserción.
 *
 * @property int $id
 * @property int $sesion_caja_id
 * @property TipoMovimientoCaja $tipo
 * @property int $monto_centavos
 * @property string $motivo
 * @property int|null $cuenta_contraparte_id
 * @property int|null $transferencia_interna_id
 * @property int|null $pago_id
 * @property int|null $documento_saldo_id
 * @property string $clave_idempotencia
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MovimientoCaja extends Model
{
    use RegistroFinanciero;

    protected $table = 'movimientos_caja';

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
            'tipo' => TipoMovimientoCaja::class,
            'monto_centavos' => 'integer',
            'cuenta_contraparte_id' => 'integer',
            'transferencia_interna_id' => 'integer',
            'pago_id' => 'integer',
            'documento_saldo_id' => 'integer',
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
     * @return BelongsTo<CuentaFinanciera, $this>
     */
    public function cuentaContraparte(): BelongsTo
    {
        return $this->belongsTo(CuentaFinanciera::class, 'cuenta_contraparte_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
