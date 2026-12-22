<?php

namespace App\Http\Requests\Admin\Finanzas;

use App\Enums\MetodoPago;
use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Préstamo recibido, aportación o retiro de capital (sección de financiamiento; nunca resultados).
 */
class RegistrarFinanciamientoRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        return $this->user()?->can('finanzas.financiamiento.registrar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tipo' => ['required', Rule::in(['prestamo', 'aportacion', 'retiro'])],
            'cuenta_financiera_id' => $this->reglasCuentaActiva(),
            'metodo' => ['required', Rule::enum(MetodoPago::class)],
            'monto' => $this->reglasPesos(),
            'fecha' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'concepto' => ['required_if:tipo,prestamo', 'nullable', 'string', 'max:200'],
            'fecha_vencimiento' => ['nullable', 'date_format:Y-m-d'],
            'referencia' => ['nullable', 'string', 'max:120'],
            'clave_idempotencia' => $this->reglasClave(),
        ];
    }
}
