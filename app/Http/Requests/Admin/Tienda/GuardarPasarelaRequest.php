<?php

namespace App\Http\Requests\Admin\Tienda;

use App\Enums\TipoCuentaFinanciera;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarPasarelaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('tienda.pasarela.configurar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'merchant_id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9]+$/'],
            'llave_publica' => ['nullable', 'string', 'max:60', 'starts_with:pk_'],
            'llave_privada' => ['nullable', 'string', 'max:60', 'starts_with:sk_'],
            'webhook_usuario' => ['nullable', 'string', 'max:60'],
            'webhook_password' => ['nullable', 'string', 'min:16', 'max:120'],
            'cuenta_financiera_id' => ['nullable', 'integer', Rule::exists('cuentas_financieras', 'id')->where('tipo', TipoCuentaFinanciera::Pasarela->value)->where('activa', true)],
            'metodo_tarjeta' => ['boolean'],
            'metodo_tienda' => ['boolean'],
            'metodo_spei' => ['boolean'],
            'usar_3ds' => ['boolean'],
            'minutos_reserva' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'horas_vigencia_referencia' => ['nullable', 'integer', 'min:1', 'max:720'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'llave_publica.starts_with' => 'La llave pública de Openpay empieza con «pk_».',
            'llave_privada.starts_with' => 'La llave privada de Openpay empieza con «sk_».',
            'merchant_id.regex' => 'El ID de comercio solo lleva letras y números.',
        ];
    }

    /**
     * @return array{merchant_id: string|null, llave_publica: string|null, llave_privada: string|null, webhook_usuario: string|null, webhook_password: string|null, cuenta_financiera_id: int|null, metodo_tarjeta: bool, metodo_tienda: bool, metodo_spei: bool, usar_3ds: bool, minutos_reserva: int|null, horas_vigencia_referencia: int|null}
     */
    public function datos(): array
    {
        $texto = fn (string $campo): ?string => $this->filled($campo) ? trim((string) $this->string($campo)) : null;
        $entero = fn (string $campo): ?int => $this->filled($campo) ? $this->integer($campo) : null;

        return [
            'merchant_id' => $texto('merchant_id'),
            'llave_publica' => $texto('llave_publica'),
            'llave_privada' => $texto('llave_privada'),
            'webhook_usuario' => $texto('webhook_usuario'),
            'webhook_password' => $texto('webhook_password'),
            'cuenta_financiera_id' => $entero('cuenta_financiera_id'),
            'metodo_tarjeta' => $this->boolean('metodo_tarjeta'),
            'metodo_tienda' => $this->boolean('metodo_tienda'),
            'metodo_spei' => $this->boolean('metodo_spei'),
            'usar_3ds' => $this->boolean('usar_3ds'),
            'minutos_reserva' => $entero('minutos_reserva'),
            'horas_vigencia_referencia' => $entero('horas_vigencia_referencia'),
        ];
    }
}
