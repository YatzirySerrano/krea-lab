<?php

namespace App\Http\Requests\Admin\Personal;

use App\Models\RegistroAsistencia;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta o corrección de un registro de asistencia. Horas en hora local comercial (`Y-m-d\TH:i`).
 * Una corrección exige motivo.
 */
class RegistrarAsistenciaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $registro = $this->route('registro');

        return $registro instanceof RegistroAsistencia
            ? $this->user()?->can('update', $registro) ?? false
            : $this->user()?->can('create', RegistroAsistencia::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['salida', 'notas'] as $campo) {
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
        $esCorreccion = $this->route('registro') instanceof RegistroAsistencia;

        return [
            'empleado_id' => [Rule::requiredIf(! $esCorreccion), Rule::prohibitedIf($esCorreccion), 'integer', Rule::exists('empleados', 'id')],
            'entrada' => ['required', 'date_format:Y-m-d\TH:i'],
            'salida' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'notas' => [$esCorreccion ? 'required' : 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['empleado_id' => 'empleado', 'notas' => $this->route('registro') ? 'motivo de la corrección' : 'notas'];
    }
}
