<?php

namespace App\Models;

use App\Enums\DireccionPago;
use App\Enums\EstadoPago;
use App\Enums\MetodoPago;
use App\Enums\TipoPago;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Cobro o pago de dinero. Genera exactamente un movimiento financiero; nunca es ingreso ni gasto.
 *
 * @property int $id
 * @property string $folio
 * @property string $uuid
 * @property DireccionPago $direccion
 * @property TipoPago $tipo
 * @property int $cuenta_financiera_id
 * @property MetodoPago $metodo
 * @property int $monto_centavos
 * @property int $saldo_no_aplicado_centavos
 * @property Carbon $fecha_pago
 * @property int|null $pedido_id
 * @property string|null $contraparte_type
 * @property int|null $contraparte_id
 * @property int|null $intento_pago_id
 * @property int $categoria_financiera_id
 * @property string|null $referencia
 * @property string|null $notas
 * @property string $clave_idempotencia
 * @property int $periodo_financiero_id
 * @property EstadoPago $estado
 * @property int|null $revierte_a_id
 * @property string|null $motivo_cancelacion
 * @property int|null $cancelado_por
 * @property Carbon|null $cancelado_en
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Pago extends Model
{
    use RegistroFinanciero;

    protected $table = 'pagos';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return ['saldo_no_aplicado_centavos', 'estado', 'motivo_cancelacion', 'cancelado_por', 'cancelado_en', 'notas'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direccion' => DireccionPago::class,
            'tipo' => TipoPago::class,
            'cuenta_financiera_id' => 'integer',
            'metodo' => MetodoPago::class,
            'monto_centavos' => 'integer',
            'saldo_no_aplicado_centavos' => 'integer',
            'fecha_pago' => 'datetime',
            'pedido_id' => 'integer',
            'contraparte_id' => 'integer',
            'intento_pago_id' => 'integer',
            'categoria_financiera_id' => 'integer',
            'periodo_financiero_id' => 'integer',
            'estado' => EstadoPago::class,
            'revierte_a_id' => 'integer',
            'cancelado_por' => 'integer',
            'cancelado_en' => 'datetime',
            'creado_por' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CuentaFinanciera, $this>
     */
    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(CuentaFinanciera::class, 'cuenta_financiera_id');
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function contraparte(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<IntentoPago, $this>
     */
    public function intentoPago(): BelongsTo
    {
        return $this->belongsTo(IntentoPago::class, 'intento_pago_id');
    }

    /**
     * @return BelongsTo<CategoriaFinanciera, $this>
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaFinanciera::class, 'categoria_financiera_id');
    }

    /**
     * @return BelongsTo<PeriodoFinanciero, $this>
     */
    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoFinanciero::class, 'periodo_financiero_id');
    }

    /**
     * @return HasMany<AplicacionPago, $this>
     */
    public function aplicaciones(): HasMany
    {
        return $this->hasMany(AplicacionPago::class, 'pago_id');
    }

    /**
     * @return HasMany<Reembolso, $this>
     */
    public function reembolsos(): HasMany
    {
        return $this->hasMany(Reembolso::class, 'pago_origen_id');
    }

    /**
     * @return MorphOne<MovimientoFinanciero, $this>
     */
    public function movimiento(): MorphOne
    {
        return $this->morphOne(MovimientoFinanciero::class, 'origen');
    }

    /**
     * @return HasOne<Pago, $this>
     */
    public function reversa(): HasOne
    {
        return $this->hasOne(Pago::class, 'revierte_a_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
