<?php

namespace App\Http\Requests\Tienda;

use App\Actions\Tienda\GestionarCarrito;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Solo variante, cantidad y respuestas de personalización. Cualquier precio enviado por el navegador se ignora.
 */
class AgregarAlCarritoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'variante_id' => ['required', 'integer', 'exists:variantes_producto,id'],
            'cantidad' => ['required', 'integer', 'min:1', 'max:'.GestionarCarrito::cantidadMaxima()],
            'personalizacion' => ['nullable', 'array', 'max:30'],
            'personalizacion.*' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['variante_id' => 'producto', 'cantidad' => 'cantidad'];
    }
}
