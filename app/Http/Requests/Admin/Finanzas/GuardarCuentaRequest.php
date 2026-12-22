<?php

namespace App\Http\Requests\Admin\Finanzas;

use App\Actions\Catalogo\Importe;
use App\Enums\TipoCuentaFinanciera;
use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarCuentaRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        return $this->user()?->can('finanzas.cuentas.administrar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:120'],
            'tipo' => ['required', Rule::enum(TipoCuentaFinanciera::class)],
            'banco' => ['nullable', 'string', 'max:120'],
            'ultimos_digitos' => ['nullable', 'digits:4'],
            'saldo_inicial' => ['required', 'string', 'regex:/^-?\d{1,10}(\.\d{1,2})?$/'],
            'fecha_saldo_inicial' => ['required', 'date_format:Y-m-d'],
            'activa' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(): array
    {
        $saldo = $this->string('saldo_inicial')->trim()->toString();
        $negativo = str_starts_with($saldo, '-');
        $centavos = Importe::aCentavos(ltrim($saldo, '-'));

        return [
            ...$this->safe()->only(['nombre', 'tipo', 'banco', 'ultimos_digitos', 'fecha_saldo_inicial']),
            'saldo_inicial_centavos' => $negativo ? -$centavos : $centavos,
            'activa' => $this->boolean('activa', true),
        ];
    }
}
