<?php

namespace App\Models;

use App\Enums\MetodoIntentoPago;
use App\Enums\PasarelaPago;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Configuración de la pasarela (docs/OPENPAY.md §9.2). Solo modo `sandbox`.
 *
 * Secretos: `llave_privada` y `webhook_password` con cast `encrypted`, ocultos en serialización y excluidos de la
 * auditoría (`GuardarConfiguracionPasarela` registra solo qué campos cambiaron, nunca sus valores).
 *
 * @property int $id
 * @property PasarelaPago $pasarela
 * @property string $modo
 * @property string|null $merchant_id
 * @property string|null $llave_publica
 * @property string|null $llave_privada
 * @property string|null $webhook_usuario
 * @property string|null $webhook_password
 * @property int|null $cuenta_financiera_id
 * @property bool $metodo_tarjeta
 * @property bool $metodo_tienda
 * @property bool $metodo_spei
 * @property bool $usar_3ds
 * @property int|null $minutos_reserva
 * @property int|null $horas_vigencia_referencia
 * @property string|null $codigo_verificacion_webhook
 * @property Carbon|null $verificacion_recibida_en
 * @property int|null $actualizado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ConfiguracionPasarela extends Model
{
    public const string MODO_SANDBOX = 'sandbox';

    protected $table = 'configuraciones_pasarela';

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @var list<string>
     */
    protected $hidden = ['llave_privada', 'webhook_password'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pasarela' => PasarelaPago::class,
            'llave_privada' => 'encrypted',
            'webhook_password' => 'encrypted',
            'cuenta_financiera_id' => 'integer',
            'metodo_tarjeta' => 'boolean',
            'metodo_tienda' => 'boolean',
            'metodo_spei' => 'boolean',
            'usar_3ds' => 'boolean',
            'minutos_reserva' => 'integer',
            'horas_vigencia_referencia' => 'integer',
            'verificacion_recibida_en' => 'datetime',
            'actualizado_por' => 'integer',
        ];
    }

    /**
     * Fila vigente de Openpay en sandbox (sin guardar si aún no existe).
     */
    public static function vigente(): self
    {
        return self::query()->where('pasarela', PasarelaPago::Openpay->value)->where('modo', self::MODO_SANDBOX)->first()
            ?? (new self)->forceFill(['pasarela' => PasarelaPago::Openpay, 'modo' => self::MODO_SANDBOX]);
    }

    /**
     * @return BelongsTo<CuentaFinanciera, $this>
     */
    public function cuentaFinanciera(): BelongsTo
    {
        return $this->belongsTo(CuentaFinanciera::class, 'cuenta_financiera_id');
    }

    public function merchantId(): ?string
    {
        return $this->merchant_id ?: (is_string(config('pagos.openpay.merchant_id')) ? config('pagos.openpay.merchant_id') : null);
    }

    public function llavePublica(): ?string
    {
        return $this->llave_publica ?: (is_string(config('pagos.openpay.llave_publica')) ? config('pagos.openpay.llave_publica') : null);
    }

    public function llavePrivada(): ?string
    {
        return $this->llave_privada ?: (is_string(config('pagos.openpay.llave_privada')) ? config('pagos.openpay.llave_privada') : null);
    }

    public function usuarioWebhook(): ?string
    {
        return $this->webhook_usuario ?: (is_string(config('pagos.openpay.webhook_usuario')) ? config('pagos.openpay.webhook_usuario') : null);
    }

    public function passwordWebhook(): ?string
    {
        return $this->webhook_password ?: (is_string(config('pagos.openpay.webhook_password')) ? config('pagos.openpay.webhook_password') : null);
    }

    public function tieneCredencialesOpenpay(): bool
    {
        return $this->merchantId() !== null && $this->llavePrivada() !== null && $this->llavePublica() !== null;
    }

    public function minutosReserva(): int
    {
        $respaldo = config('pagos.reservas.minutos_tarjeta');

        return $this->minutos_reserva ?? (is_int($respaldo) ? $respaldo : 30);
    }

    public function horasVigenciaReferencia(): int
    {
        $respaldo = config('pagos.reservas.horas_referencia');

        return $this->horas_vigencia_referencia ?? (is_int($respaldo) ? $respaldo : 48);
    }

    /**
     * @return list<MetodoIntentoPago>
     */
    public function metodosHabilitados(): array
    {
        return array_values(array_filter([
            $this->metodo_tarjeta ? MetodoIntentoPago::Tarjeta : null,
            $this->metodo_tienda ? MetodoIntentoPago::Tienda : null,
            $this->metodo_spei ? MetodoIntentoPago::Spei : null,
        ]));
    }
}
