<?php

namespace App\Http\Requests\Admin\Finanzas;

use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use App\Models\TransferenciaInterna;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RegistrarTransferenciaRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        return $this->user()?->can('create', TransferenciaInterna::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cuenta_origen_id' => $this->reglasCuentaActiva(),
            'cuenta_destino_id' => [...$this->reglasCuentaActiva(), 'different:cuenta_origen_id'],
            'monto' => $this->reglasPesos(),
            'fecha' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'motivo' => ['nullable', 'string', 'max:300'],
            'clave_idempotencia' => $this->reglasClave(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['cuenta_destino_id.different' => 'La cuenta destino debe ser distinta de la de origen.', '*.regex' => 'Captura el importe en pesos, con hasta dos decimales.'];
    }
}
