<?php

namespace App\Http\Requests\Admin\PuntoVenta;

use App\Http\Requests\Admin\Finanzas\Concerns\ReglasFinancieras;
use App\Models\SesionCaja;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AbrirSesionCajaRequest extends FormRequest
{
    use ReglasFinancieras;

    public function authorize(): bool
    {
        return $this->user()?->can('create', SesionCaja::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'caja_id' => ['required', 'integer', Rule::exists('cajas', 'id')->where('activa', true)],
            'fondo' => $this->reglasPesos(),
            'notas' => ['nullable', 'string', 'max:500'],
            'clave_idempotencia' => $this->reglasClave(),
        ];
    }
}
