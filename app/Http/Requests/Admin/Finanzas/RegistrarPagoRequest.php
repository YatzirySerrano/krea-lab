<?php

namespace App\Http\Requests\Admin\Finanzas;

use App\Enums\MetodoPago;
use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use App\Models\CuentaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\Pedido;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cobro manual de un pedido o pago/cobro de un documento de saldo. Autoriza contra la policy del recurso de la
 * ruta. `clave_idempotencia` evita registrar dos veces el mismo envío.
 */
class RegistrarPagoRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        $usuario = $this->user();
        $pedido = $this->route('pedido');
        $documento = $this->route('documento');

        return match (true) {
            $usuario === null => false,
            $pedido instanceof Pedido => $usuario->can('registrarCobro', $pedido),
            $documento instanceof DocumentoSaldo => $usuario->can('pagar', $documento) || $usuario->can('cobrar', $documento),
            default => false,
        };
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cuenta_financiera_id' => $this->reglasCuentaActiva(),
            'metodo' => ['required', Rule::enum(MetodoPago::class)],
            'monto' => $this->reglasPesos(),
            'fecha' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'referencia' => ['nullable', 'string', 'max:120'],
            'notas' => ['nullable', 'string', 'max:500'],
            'clave_idempotencia' => $this->reglasClave(),
        ];
    }

    /**
     * @return array{cuenta: CuentaFinanciera, metodo: MetodoPago, monto: int, fecha: CarbonImmutable, referencia: string|null, notas: string|null, clave: string}
     */
    public function datosPago(): array
    {
        return [
            'cuenta' => $this->cuenta(),
            'metodo' => MetodoPago::from($this->string('metodo')->toString()),
            'monto' => $this->centavos('monto'),
            'fecha' => $this->instante('fecha'),
            'referencia' => $this->filled('referencia') ? $this->string('referencia')->toString() : null,
            'notas' => $this->filled('notas') ? $this->string('notas')->toString() : null,
            'clave' => $this->string('clave_idempotencia')->toString(),
        ];
    }
}
