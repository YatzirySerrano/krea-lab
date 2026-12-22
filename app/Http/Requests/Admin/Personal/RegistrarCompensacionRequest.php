<?php

namespace App\Http\Requests\Admin\Personal;

use App\Actions\Catalogo\Importe;
use App\Enums\PeriodicidadPago;
use App\Models\Empleado;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cambio de sueldo base, capturado en pesos (hasta 2 decimales) y convertido a centavos sin float.
 */
class RegistrarCompensacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $empleado = $this->route('empleado');

        return $empleado instanceof Empleado && ($this->user()?->can('gestionarCompensaciones', $empleado) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sueldo_base' => ['required', 'string', 'regex:'.Importe::PATRON_PESOS, 'not_regex:/^0+(\.0+)?$/'],
            'periodicidad' => ['required', Rule::enum(PeriodicidadPago::class)],
            'vigente_desde' => ['required', 'date_format:Y-m-d'],
            'motivo' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function sueldoBaseCentavos(): int
    {
        return Importe::aCentavos($this->string('sueldo_base')->toString());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sueldo_base.regex' => 'Captura el sueldo en pesos, sin separadores de miles y con hasta dos decimales.',
            'sueldo_base.not_regex' => 'El sueldo debe ser mayor a cero.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['sueldo_base' => 'sueldo base', 'vigente_desde' => 'inicio de vigencia'];
    }
}
