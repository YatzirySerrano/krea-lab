<?php

namespace App\Models;

use App\Enums\EstadoTransferencia;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Transferencia entre cuentas propias: dos movimientos ligados, sin efecto en resultados.
 *
 * @property int $id
 * @property string $folio
 * @property int $cuenta_origen_id
 * @property int $cuenta_destino_id
 * @property int $monto_centavos
 * @property Carbon $fecha
 * @property string|null $motivo
 * @property EstadoTransferencia $estado
 * @property int $periodo_financiero_id
 * @property string $clave_idempotencia
 * @property int|null $revierte_a_id
 * @property string|null $motivo_cancelacion
 * @property int|null $cancelado_por
 * @property Carbon|null $cancelado_en
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TransferenciaInterna extends Model
{
    use RegistroFinanciero;

    protected $table = 'transferencias_internas';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return ['estado', 'motivo_cancelacion', 'cancelado_por', 'cancelado_en'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cuenta_origen_id' => 'integer',
            'cuenta_destino_id' => 'integer',
            'monto_centavos' => 'integer',
            'fecha' => 'datetime',
            'estado' => EstadoTransferencia::class,
            'periodo_financiero_id' => 'integer',
            'revierte_a_id' => 'integer',
            'cancelado_por' => 'integer',
            'cancelado_en' => 'datetime',
            'creado_por' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CuentaFinanciera, $this>
     */
    public function cuentaOrigen(): BelongsTo
    {
        return $this->belongsTo(CuentaFinanciera::class, 'cuenta_origen_id');
    }

    /**
     * @return BelongsTo<CuentaFinanciera, $this>
     */
    public function cuentaDestino(): BelongsTo
    {
        return $this->belongsTo(CuentaFinanciera::class, 'cuenta_destino_id');
    }

    /**
     * @return MorphMany<MovimientoFinanciero, $this>
     */
    public function movimientos(): MorphMany
    {
        return $this->morphMany(MovimientoFinanciero::class, 'origen');
    }

    /**
     * @return HasOne<TransferenciaInterna, $this>
     */
    public function reversa(): HasOne
    {
        return $this->hasOne(TransferenciaInterna::class, 'revierte_a_id');
    }
}
