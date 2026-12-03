<?php

namespace App\Http\Requests\Admin\Compras;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class GuardarProveedorRequest extends FormRequest
{
    /**
     * RFC mexicano: 3 (persona moral) o 4 (persona física) letras, fecha AAMMDD y homoclave de 3 caracteres.
     */
    public const PATRON_RFC = '/^[A-ZÑ&]{3,4}\d{2}(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])[A-Z\d]{2}[A\d]$/u';

    public function authorize(): bool
    {
        return $this->user()?->can('compras.proveedores.gestionar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $rfc = $this->input('rfc');

        if (is_string($rfc)) {
            $rfc = mb_strtoupper(preg_replace('/[\s-]+/', '', $rfc) ?? '');
            $this->merge(['rfc' => $rfc === '' ? null : $rfc]);
        }

        if (is_string($this->input('correo'))) {
            $this->merge(['correo' => mb_strtolower(trim($this->input('correo'))) ?: null]);
        }

        foreach (['razon_social', 'telefono', 'sitio_web', 'direccion', 'condiciones_comerciales', 'dias_credito', 'notas'] as $campo) {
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
            'nombre_comercial' => ['required', 'string', 'max:160'],
            'razon_social' => ['nullable', 'string', 'max:200'],
            'rfc' => ['nullable', 'string', 'max:13', 'regex:'.self::PATRON_RFC],
            'correo' => ['nullable', 'email', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'sitio_web' => ['nullable', 'url', 'max:255'],
            'direccion' => ['nullable', 'string', 'max:500'],
            'condiciones_comerciales' => ['nullable', 'string', 'max:2000'],
            'dias_credito' => ['nullable', 'integer', 'min:0', 'max:365'],
            'notas' => ['nullable', 'string', 'max:2000'],
            'activo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nombre_comercial' => 'nombre comercial',
            'razon_social' => 'razón social',
            'rfc' => 'RFC',
            'sitio_web' => 'sitio web',
            'direccion' => 'dirección',
            'condiciones_comerciales' => 'condiciones comerciales',
            'dias_credito' => 'días de crédito',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['rfc.regex' => 'El RFC no tiene un formato válido (p. ej. ABC010203XY1 o ABCD010203XY1).'];
    }
}
