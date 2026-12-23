<?php

namespace App\Http\Requests\Cuenta;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class GuardarDireccionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'etiqueta' => ['nullable', 'string', 'max:60'],
            'destinatario' => ['required', 'string', 'max:160'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'calle' => ['required', 'string', 'max:200'],
            'numero_exterior' => ['required', 'string', 'max:20'],
            'numero_interior' => ['nullable', 'string', 'max:20'],
            'colonia' => ['required', 'string', 'max:120'],
            'municipio' => ['required', 'string', 'max:120'],
            'estado' => ['required', 'string', 'max:80'],
            'codigo_postal' => ['required', 'regex:/^\d{5}$/'],
            'referencias' => ['nullable', 'string', 'max:500'],
            'es_predeterminada' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['codigo_postal.regex' => 'El código postal debe tener 5 dígitos.'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['numero_exterior' => 'número exterior', 'municipio' => 'municipio o alcaldía', 'codigo_postal' => 'código postal'];
    }
}
