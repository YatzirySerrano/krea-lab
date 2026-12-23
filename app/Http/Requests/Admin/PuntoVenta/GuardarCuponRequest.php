<?php

namespace App\Http\Requests\Admin\PuntoVenta;

use App\Models\Promocion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarCuponRequest extends FormRequest
{
    public function authorize(): bool
    {
        $promocion = $this->route('promocion');

        return $promocion instanceof Promocion && ($this->user()?->can('update', $promocion) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('codigo'))) {
            $this->merge(['codigo' => mb_strtoupper(trim($this->input('codigo')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'codigo' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('cupones', 'codigo')],
            'limite_usos' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'limite_usos_por_cliente' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['codigo.regex' => 'Usa solo letras, números, guion y guion bajo.', 'codigo.unique' => 'Ese código ya existe.'];
    }
}
