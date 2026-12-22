<?php

namespace App\Models;

use App\Enums\MotivoNotaCredito;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Nota de crédito interna (no fiscal) ligada a una venta.
 *
 * @property int $id
 * @property string $folio
 * @property int $venta_id
 * @property int|null $cliente_id
 * @property MotivoNotaCredito $motivo
 * @property string|null $descripcion
 * @property Carbon $fecha
 * @property int $subtotal_centavos
 * @property int $impuesto_centavos
 * @property int $total_centavos
 * @property int $periodo_financiero_id
 * @property string $clave_idempotencia
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class NotaCredito extends Model
{
    use RegistroFinanciero;

    protected $table = 'notas_credito';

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
            'venta_id' => 'integer',
            'cliente_id' => 'integer',
            'motivo' => MotivoNotaCredito::class,
            'fecha' => 'datetime',
            'subtotal_centavos' => 'integer',
            'impuesto_centavos' => 'integer',
            'total_centavos' => 'integer',
            'periodo_financiero_id' => 'integer',
            'creado_por' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Venta, $this>
     */
    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * @return HasMany<LineaNotaCredito, $this>
     */
    public function lineas(): HasMany
    {
        return $this->hasMany(LineaNotaCredito::class, 'nota_credito_id');
    }

    /**
     * @return HasMany<Reembolso, $this>
     */
    public function reembolsos(): HasMany
    {
        return $this->hasMany(Reembolso::class, 'nota_credito_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
