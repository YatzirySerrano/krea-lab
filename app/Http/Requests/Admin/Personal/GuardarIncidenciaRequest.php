<?php

namespace App\Http\Requests\Admin\Personal;

use App\Models\Empleado;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarIncidenciaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $empleado = $this->route('empleado');

        return $empleado instanceof Empleado && ($this->user()?->can('gestionarIncidencias', $empleado) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tipo_incidencia_id' => ['required', 'integer', Rule::exists('tipos_incidencia', 'id')->where('activo', true)],
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['tipo_incidencia_id' => 'tipo de incidencia', 'descripcion' => 'descripción'];
    }
}
