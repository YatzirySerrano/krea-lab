<?php

namespace App\Http\Requests\Admin\Finanzas;

use App\Enums\MetodoPago;
use App\Enums\TipoResultado;
use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use App\Models\CategoriaFinanciera;
use App\Models\CuentaFinanciera;
use App\Models\Proveedor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Gasto o compra devengada: crea la cuenta por pagar y, si se pagó de contado, el pago y su aplicación.
 */
class RegistrarGastoRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        return $this->user()?->can('finanzas.gastos.registrar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tipos = array_map(fn (TipoResultado $t): string => $t->value, TipoResultado::registrablesComoGasto());

        return [
            'categoria_financiera_id' => ['required', 'integer', Rule::exists('categorias_financieras', 'id')->where('activa', true)->whereIn('tipo_resultado', $tipos)],
            'concepto' => ['required', 'string', 'max:200'],
            'proveedor_id' => ['nullable', 'integer', Rule::exists('proveedores', 'id')],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'fecha_vencimiento' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:fecha'],
            'subtotal' => $this->reglasPesos(),
            'impuesto' => $this->reglasPesos(false),
            'referencia_externa' => ['nullable', 'string', 'max:120'],
            'contado' => ['boolean'],
            'cuenta_financiera_id' => ['required_if_accepted:contado', 'nullable', 'integer', Rule::exists('cuentas_financieras', 'id')->where('activa', true)],
            'metodo' => ['required_if_accepted:contado', 'nullable', Rule::enum(MetodoPago::class)],
            'clave_idempotencia' => $this->reglasClave(),
        ];
    }

    public function categoria(): CategoriaFinanciera
    {
        return CategoriaFinanciera::query()->findOrFail($this->integer('categoria_financiera_id'));
    }

    public function proveedor(): ?Proveedor
    {
        return $this->filled('proveedor_id') ? Proveedor::query()->find($this->integer('proveedor_id')) : null;
    }

    /**
     * @return array{cuenta: CuentaFinanciera, metodo: MetodoPago, clave_idempotencia: string}|null
     */
    public function pagoContado(): ?array
    {
        return $this->boolean('contado') ? [
            'cuenta' => $this->cuenta(),
            'metodo' => MetodoPago::from($this->string('metodo')->toString()),
            'clave_idempotencia' => $this->string('clave_idempotencia')->toString().':pago',
        ] : null;
    }
}
