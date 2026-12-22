<?php

namespace App\Http\Requests\Admin\Comercial;

use App\Enums\TipoPersona;
use App\Models\Cliente;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta y edición de clientes en el ERP. Los datos fiscales son opcionales y sin validación fiscal
 * (FINANCIAL_RULES §12): el sistema no emite CFDI.
 */
class GuardarClienteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $cliente = $this->route('cliente');

        return $cliente instanceof Cliente
            ? $this->user()?->can('update', $cliente) ?? false
            : $this->user()?->can('create', Cliente::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['correo', 'telefono', 'rfc', 'razon_social', 'regimen_fiscal', 'codigo_postal_fiscal', 'uso_cfdi', 'notas'] as $campo) {
            if ($this->input($campo) === '') {
                $this->merge([$campo => null]);
            }
        }

        if ($this->filled('rfc')) {
            $this->merge(['rfc' => mb_strtoupper(trim($this->string('rfc')->toString()))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tipo_persona' => ['required', Rule::enum(TipoPersona::class)],
            'nombre' => ['required', 'string', 'max:160'],
            'correo' => ['nullable', 'email', 'max:160'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'rfc' => ['nullable', 'string', 'between:12,13', 'alpha_num'],
            'razon_social' => ['nullable', 'string', 'max:200'],
            'regimen_fiscal' => ['nullable', 'string', 'max:10'],
            'codigo_postal_fiscal' => ['nullable', 'digits:5'],
            'uso_cfdi' => ['nullable', 'string', 'max:10'],
            'notas' => ['nullable', 'string', 'max:2000'],
            'activo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(): array
    {
        return [...$this->safe()->except('activo'), 'activo' => $this->boolean('activo', true)];
    }
}
