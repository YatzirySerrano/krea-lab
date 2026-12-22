<?php

namespace App\Models;

use App\Enums\CanalPedido;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Venta reconocida (ingreso) al entregar. Inmutable: se corrige con notas de crédito.
 *
 * @property int $id
 * @property string $folio
 * @property int|null $pedido_id
 * @property int|null $cliente_id
 * @property CanalPedido $canal
 * @property int $importe_bruto_centavos
 * @property int $descuento_centavos
 * @property int $subtotal_centavos
 * @property int $impuesto_centavos
 * @property int $total_centavos
 * @property Carbon $reconocida_en
 * @property int $periodo_financiero_id
 * @property string $clave_idempotencia
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Venta extends Model
{
    use RegistroFinanciero;

    protected $table = 'ventas';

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
            'pedido_id' => 'integer',
            'cliente_id' => 'integer',
            'canal' => CanalPedido::class,
            'importe_bruto_centavos' => 'integer',
            'descuento_centavos' => 'integer',
            'subtotal_centavos' => 'integer',
            'impuesto_centavos' => 'integer',
            'total_centavos' => 'integer',
            'reconocida_en' => 'datetime',
            'periodo_financiero_id' => 'integer',
            'creado_por' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_id');
    }

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * @return HasMany<LineaVenta, $this>
     */
    public function lineas(): HasMany
    {
        return $this->hasMany(LineaVenta::class, 'venta_id');
    }

    /**
     * @return HasMany<NotaCredito, $this>
     */
    public function notasCredito(): HasMany
    {
        return $this->hasMany(NotaCredito::class, 'venta_id');
    }

    /**
     * @return BelongsTo<PeriodoFinanciero, $this>
     */
    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoFinanciero::class, 'periodo_financiero_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
