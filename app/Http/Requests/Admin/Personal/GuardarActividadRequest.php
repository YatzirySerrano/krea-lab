<?php

namespace App\Http\Requests\Admin\Personal;

use App\Enums\EstadoActividadEmpleado;
use App\Models\Empleado;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarActividadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $empleado = $this->route('empleado');

        return $empleado instanceof Empleado && ($this->user()?->can('gestionarActividades', $empleado) ?? false);
    }

    protected function prepareForValidation(): void
    {
        foreach (['descripcion', 'fecha_limite'] as $campo) {
            if ($this->input($campo) === '') {
                $this->merge([$campo => null]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:160'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'estado' => ['required', Rule::enum(EstadoActividadEmpleado::class)],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'fecha_limite' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:fecha'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['titulo' => 'título', 'descripcion' => 'descripción', 'fecha_limite' => 'fecha límite'];
    }
}
