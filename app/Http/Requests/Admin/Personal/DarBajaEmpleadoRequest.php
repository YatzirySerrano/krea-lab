<?php

namespace App\Http\Requests\Admin\Personal;

use App\Models\Empleado;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DarBajaEmpleadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $empleado = $this->route('empleado');

        return $empleado instanceof Empleado && ($this->user()?->can('darBaja', $empleado) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'fecha_baja' => ['required', 'date_format:Y-m-d'],
            'motivo_baja' => ['required', 'string', 'min:3', 'max:500'],
            'desactivar_usuario' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['fecha_baja' => 'fecha de baja', 'motivo_baja' => 'motivo de la baja'];
    }
}
