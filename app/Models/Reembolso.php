<?php

namespace App\Models;

use App\Enums\EstadoReembolso;
use App\Enums\MotivoReembolso;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Reembolso de un pago de entrada; genera un pago de salida `reembolso_cliente`.
 *
 * @property int $id
 * @property int $pago_origen_id
 * @property int|null $pago_salida_id
 * @property int|null $nota_credito_id
 * @property int|null $intento_pago_id
 * @property int $monto_centavos
 * @property MotivoReembolso $motivo
 * @property string|null $descripcion
 * @property string|null $id_reembolso_pasarela
 * @property EstadoReembolso $estado
 * @property string|null $clave_idempotencia
 * @property int $autorizado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Reembolso extends Model
{
    use RegistroFinanciero;

    protected $table = 'reembolsos';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return ['pago_salida_id', 'estado', 'id_reembolso_pasarela', 'descripcion'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pago_origen_id' => 'integer',
            'pago_salida_id' => 'integer',
            'nota_credito_id' => 'integer',
            'intento_pago_id' => 'integer',
            'monto_centavos' => 'integer',
            'motivo' => MotivoReembolso::class,
            'estado' => EstadoReembolso::class,
            'autorizado_por' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Pago, $this>
     */
    public function pagoOrigen(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'pago_origen_id');
    }

    /**
     * @return BelongsTo<Pago, $this>
     */
    public function pagoSalida(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'pago_salida_id');
    }

    /**
     * @return BelongsTo<NotaCredito, $this>
     */
    public function notaCredito(): BelongsTo
    {
        return $this->belongsTo(NotaCredito::class, 'nota_credito_id');
    }

    /**
     * @return BelongsTo<IntentoPago, $this>
     */
    public function intentoPago(): BelongsTo
    {
        return $this->belongsTo(IntentoPago::class, 'intento_pago_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function autorizadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autorizado_por');
    }
}
