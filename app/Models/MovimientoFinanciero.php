<?php

namespace App\Models;

use App\Enums\TipoMovimientoFinanciero;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Movimiento del libro de una cuenta. Solo lo crean las Actions de pagos y transferencias.
 *
 * @property int $id
 * @property int $cuenta_financiera_id
 * @property TipoMovimientoFinanciero $tipo
 * @property int $monto_centavos
 * @property Carbon $fecha_movimiento
 * @property string $origen_type
 * @property int $origen_id
 * @property int $categoria_financiera_id
 * @property int $periodo_financiero_id
 * @property Carbon|null $conciliado_en
 * @property string|null $referencia_bancaria
 * @property int|null $revierte_a_id
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MovimientoFinanciero extends Model
{
    use RegistroFinanciero;

    protected $table = 'movimientos_financieros';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return ['conciliado_en', 'referencia_bancaria'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cuenta_financiera_id' => 'integer',
            'tipo' => TipoMovimientoFinanciero::class,
            'monto_centavos' => 'integer',
            'fecha_movimiento' => 'datetime',
            'origen_id' => 'integer',
            'categoria_financiera_id' => 'integer',
            'periodo_financiero_id' => 'integer',
            'conciliado_en' => 'datetime',
            'revierte_a_id' => 'integer',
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
     * @return MorphTo<Model, $this>
     */
    public function origen(): MorphTo
    {
        return $this->morphTo();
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
}
