<?php

namespace App\Http\Requests\Admin\Maquinaria;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class GuardarPlanMantenimientoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('maquinaria.maquinas.administrar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['cada_horas', 'cada_dias', 'aviso_anticipado_porcentaje'] as $campo) {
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
        return [
            'descripcion' => ['required', 'string', 'max:255'],
            'cada_horas' => ['nullable', 'required_without:cada_dias', 'numeric', 'decimal:0,4', 'gt:0', 'max:9999999999'],
            'cada_dias' => ['nullable', 'required_without:cada_horas', 'integer', 'min:1', 'max:3650'],
            'aviso_anticipado_porcentaje' => ['nullable', 'numeric', 'decimal:0,6', 'min:0', 'max:90'],
            'activo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'descripcion' => 'descripción',
            'cada_horas' => 'cada (horas)',
            'cada_dias' => 'cada (días)',
            'aviso_anticipado_porcentaje' => 'aviso anticipado',
        ];
    }
}
