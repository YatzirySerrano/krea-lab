<?php

namespace App\Http\Requests\Admin\Personal;

use App\Models\Puesto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarPuestoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('personal.catalogos.gestionar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nombre'))) {
            $this->merge(['nombre' => trim($this->input('nombre'))]);
        }

        foreach (['descripcion', 'departamento_id'] as $campo) {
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
        $actual = $this->route('puesto');
        $departamento = $this->input('departamento_id');

        return [
            'departamento_id' => ['nullable', 'integer', Rule::exists('departamentos', 'id')],
            'nombre' => ['required', 'string', 'max:120', Rule::unique('puestos', 'nombre')
                ->where(fn ($q) => is_numeric($departamento) ? $q->where('departamento_id', (int) $departamento) : $q->whereNull('departamento_id'))
                ->ignore($actual instanceof Puesto ? $actual->id : null)],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'activo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['departamento_id' => 'departamento', 'descripcion' => 'descripción'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['nombre.unique' => 'Ya existe un puesto con ese nombre en el departamento.'];
    }
}
