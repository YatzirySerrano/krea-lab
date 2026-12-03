<?php

namespace App\Http\Requests\Admin\Configuracion;

use App\Models\CategoriaMaterial;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarCategoriaMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('configuracion.catalogos.gestionar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nombre'))) {
            $this->merge(['nombre' => trim($this->input('nombre'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $categoria = $this->route('categoria');

        return [
            'nombre' => [
                'required', 'string', 'max:100',
                Rule::unique('categorias_materiales', 'nombre')->ignore($categoria instanceof CategoriaMaterial ? $categoria->getKey() : null),
            ],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'activo' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['descripcion' => 'descripción', 'activo' => 'estado'];
    }

    /**
     * @return array{nombre: string, descripcion: string|null, activo: bool}
     */
    public function datos(): array
    {
        $descripcion = trim($this->string('descripcion')->value());

        return [
            'nombre' => $this->string('nombre')->value(),
            'descripcion' => $descripcion === '' ? null : $descripcion,
            'activo' => $this->boolean('activo'),
        ];
    }
}
