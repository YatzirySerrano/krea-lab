<?php

namespace App\Http\Requests\Admin\Configuracion;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el formato de la serie. Que el siguiente número no disminuya se comprueba en el controlador
 * contra el valor vigente con bloqueo de fila, porque el generador de folios puede avanzarlo en paralelo.
 */
class ActualizarSecuenciaFolioRequest extends FormRequest
{
    public const int NUMERO_MAXIMO = 999_999_999_999;

    public function authorize(): bool
    {
        return $this->user()?->can('configuracion.folios.gestionar') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $prefijo = $this->input('prefijo');

        $this->merge(['prefijo' => is_string($prefijo) ? mb_strtoupper(trim($prefijo)) : '']);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'prefijo' => ['present', 'string', 'max:20', 'regex:/^[A-Z0-9-]*$/'],
            'longitud' => ['required', 'integer', 'min:3', 'max:12'],
            'siguiente_numero' => ['required', 'integer', 'min:1', 'max:'.self::NUMERO_MAXIMO],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['longitud' => 'longitud', 'siguiente_numero' => 'siguiente número'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['prefijo.regex' => 'El prefijo solo admite letras mayúsculas sin acentos, números y guiones.'];
    }
}
