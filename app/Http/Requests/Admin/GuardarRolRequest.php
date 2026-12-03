<?php

namespace App\Http\Requests\Admin;

use App\Models\Rol;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarRolRequest extends FormRequest
{
    public function authorize(): bool
    {
        $rol = $this->route('rol');

        return $rol instanceof Rol
            ? $this->user()?->can('update', $rol) ?? false
            : $this->user()?->can('create', Rol::class) ?? false;
    }

    /**
     * Solo se aceptan permisos del catálogo controlado.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rol = $this->route('rol');

        return [
            'etiqueta' => [
                'required', 'string', 'max:100',
                Rule::unique('roles', 'etiqueta')->ignore($rol instanceof Rol ? $rol->getKey() : null),
            ],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'permisos' => ['present', 'array'],
            'permisos.*' => ['string', Rule::in(CatalogoPermisos::nombres())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['etiqueta' => 'nombre del rol', 'descripcion' => 'descripción', 'permisos' => 'permisos'];
    }
}
