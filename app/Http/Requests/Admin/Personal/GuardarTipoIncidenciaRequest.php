<?php

namespace App\Http\Requests\Admin\Personal;

use App\Models\TipoIncidencia;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarTipoIncidenciaRequest extends FormRequest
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

        if ($this->input('descripcion') === '') {
            $this->merge(['descripcion' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $actual = $this->route('tipo');

        return [
            'nombre' => ['required', 'string', 'max:120', Rule::unique('tipos_incidencia', 'nombre')->ignore($actual instanceof TipoIncidencia ? $actual->id : null)],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'activo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['descripcion' => 'descripción'];
    }
}
