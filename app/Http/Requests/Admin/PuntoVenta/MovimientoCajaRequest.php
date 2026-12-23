<?php

namespace App\Http\Requests\Admin\PuntoVenta;

use App\Enums\TipoMovimientoCaja;
use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use App\Models\SesionCaja;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MovimientoCajaRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        $sesion = $this->route('sesion');

        return $sesion instanceof SesionCaja && ($this->user()?->can('moverEfectivo', $sesion) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tipo' => ['required', Rule::in([TipoMovimientoCaja::Entrada->value, TipoMovimientoCaja::Salida->value])],
            'monto' => $this->reglasPesos(),
            'cuenta_contraparte_id' => $this->reglasCuentaActiva(),
            'motivo' => ['required', 'string', 'min:3', 'max:250'],
            'clave_idempotencia' => $this->reglasClave(),
        ];
    }
}
