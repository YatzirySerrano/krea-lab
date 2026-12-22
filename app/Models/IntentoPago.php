<?php

namespace App\Models;

use App\Enums\EstadoIntentoPago;
use App\Enums\MetodoIntentoPago;
use App\Enums\PasarelaPago;
use App\Models\Concerns\RegistroFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Intento de cobro en pasarela (docs/OPENPAY.md §9.2). Solo esquema en este bloque.
 *
 * @property int $id
 * @property string $uuid
 * @property int $pedido_id
 * @property PasarelaPago $pasarela
 * @property MetodoIntentoPago $metodo
 * @property string $orden_id_pasarela
 * @property string|null $id_cargo_pasarela
 * @property EstadoIntentoPago $estado
 * @property int $monto_centavos
 * @property string $moneda
 * @property bool $usa_3ds
 * @property string|null $url_redireccion_3ds
 * @property array<string, mixed>|null $referencia_pago
 * @property Carbon|null $vence_en
 * @property string|null $codigo_error
 * @property string|null $id_peticion_pasarela
 * @property string|null $ip_cliente
 * @property Carbon|null $confirmado_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class IntentoPago extends Model
{
    use RegistroFinanciero;

    protected $table = 'intentos_pago';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return list<string>
     */
    public function columnasMutables(): array
    {
        return ['id_cargo_pasarela', 'estado', 'usa_3ds', 'url_redireccion_3ds', 'referencia_pago', 'vence_en', 'codigo_error', 'id_peticion_pasarela', 'confirmado_en'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pedido_id' => 'integer',
            'pasarela' => PasarelaPago::class,
            'metodo' => MetodoIntentoPago::class,
            'estado' => EstadoIntentoPago::class,
            'monto_centavos' => 'integer',
            'usa_3ds' => 'boolean',
            'referencia_pago' => 'array',
            'vence_en' => 'datetime',
            'confirmado_en' => 'datetime',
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
     * @return HasOne<Pago, $this>
     */
    public function pago(): HasOne
    {
        return $this->hasOne(Pago::class, 'intento_pago_id');
    }
}
