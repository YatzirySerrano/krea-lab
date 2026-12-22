<?php

namespace App\Http\Requests\Admin\Maquinaria;

use App\Models\TipoMaquina;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GuardarTipoMaquinaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('maquinaria.maquinas.administrar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $clave = $this->input('clave');

        if ((! is_string($clave) || trim($clave) === '') && is_string($this->input('nombre'))) {
            $clave = $this->input('nombre');
        }

        $this->merge([
            'clave' => is_string($clave) ? Str::slug($clave, '_') : null,
            'descripcion' => $this->input('descripcion') === '' ? null : $this->input('descripcion'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tipo = $this->route('tipo');

        return [
            'clave' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/', Rule::unique('tipos_maquina', 'clave')->ignore($tipo instanceof TipoMaquina ? $tipo->id : null)],
            'nombre' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'activo' => ['boolean'],
        ];
    }
}
