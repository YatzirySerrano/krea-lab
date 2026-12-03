<?php

namespace App\Http\Requests\Admin\Inventario;

use App\Models\Almacen;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarAlmacenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventario.almacenes.gestionar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('clave'))) {
            $this->merge(['clave' => mb_strtoupper(trim($this->input('clave')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $almacen = $this->route('almacen');

        return [
            'nombre' => ['required', 'string', 'max:100'],
            'clave' => [
                'required', 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/',
                Rule::unique(Almacen::class, 'clave')->ignore($almacen instanceof Almacen ? $almacen->getKey() : null),
            ],
            'direccion' => ['nullable', 'string', 'max:500'],
            'es_predeterminado' => ['boolean'],
            'activo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['clave' => 'clave', 'direccion' => 'dirección', 'es_predeterminado' => 'predeterminado'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['clave.regex' => 'La clave solo admite letras, números, guion y guion bajo.'];
    }
}
