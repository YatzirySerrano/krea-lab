<?php

namespace App\Http\Requests\Tienda;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Datos del checkout. Los importes no se reciben: se calculan en el servidor.
 */
class CheckoutRequest extends FormRequest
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
        $nueva = fn (): bool => ! $this->filled('direccion_id') && $this->filled('direccion');

        return [
            'telefono' => ['required', 'string', 'regex:/^\+?[0-9\s\-()]{10,20}$/'],
            'metodo_envio_id' => ['required', 'integer'],
            'direccion_id' => ['nullable', 'integer'],
            'direccion' => ['nullable', 'array'],
            'direccion.destinatario' => [$nueva() ? 'required' : 'nullable', 'string', 'max:160'],
            'direccion.telefono' => ['nullable', 'string', 'max:30'],
            'direccion.calle' => [$nueva() ? 'required' : 'nullable', 'string', 'max:200'],
            'direccion.numero_exterior' => [$nueva() ? 'required' : 'nullable', 'string', 'max:20'],
            'direccion.numero_interior' => ['nullable', 'string', 'max:20'],
            'direccion.colonia' => [$nueva() ? 'required' : 'nullable', 'string', 'max:120'],
            'direccion.municipio' => [$nueva() ? 'required' : 'nullable', 'string', 'max:120'],
            'direccion.estado' => [$nueva() ? 'required' : 'nullable', 'string', 'max:80'],
            'direccion.codigo_postal' => [$nueva() ? 'required' : 'nullable', 'regex:/^\d{5}$/'],
            'direccion.referencias' => ['nullable', 'string', 'max:500'],
            'guardar_direccion' => ['boolean'],
            'notas' => ['nullable', 'string', 'max:1000'],
            'acepta_terminos' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'acepta_terminos.accepted' => 'Debes aceptar los términos y condiciones para continuar.',
            'telefono.regex' => 'Escribe un teléfono de 10 dígitos (puedes incluir lada).',
            'direccion.codigo_postal.regex' => 'El código postal debe tener 5 dígitos.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'metodo_envio_id' => 'método de envío',
            'direccion.destinatario' => 'destinatario',
            'direccion.calle' => 'calle',
            'direccion.numero_exterior' => 'número exterior',
            'direccion.colonia' => 'colonia',
            'direccion.municipio' => 'municipio o alcaldía',
            'direccion.estado' => 'estado',
            'direccion.codigo_postal' => 'código postal',
        ];
    }

    /**
     * @return array{telefono: string, metodo_envio_id: int, direccion_id: int|null, direccion: array<string, mixed>|null, guardar_direccion: bool, notas: string|null}
     */
    public function datos(): array
    {
        /** @var array<string, mixed>|null $direccion */
        $direccion = $this->filled('direccion_id') ? null : $this->input('direccion');

        return [
            'telefono' => (string) $this->string('telefono'),
            'metodo_envio_id' => $this->integer('metodo_envio_id'),
            'direccion_id' => $this->filled('direccion_id') ? $this->integer('direccion_id') : null,
            'direccion' => is_array($direccion) ? $direccion : null,
            'guardar_direccion' => $this->boolean('guardar_direccion'),
            'notas' => $this->filled('notas') ? (string) $this->string('notas') : null,
        ];
    }
}
