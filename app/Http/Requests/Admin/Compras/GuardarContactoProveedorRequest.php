<?php

namespace App\Http\Requests\Admin\Compras;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class GuardarContactoProveedorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('compras.proveedores.gestionar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('correo'))) {
            $this->merge(['correo' => mb_strtolower(trim($this->input('correo'))) ?: null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:120'],
            'puesto' => ['nullable', 'string', 'max:100'],
            'correo' => ['nullable', 'email', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'es_principal' => ['boolean'],
        ];
    }
}
