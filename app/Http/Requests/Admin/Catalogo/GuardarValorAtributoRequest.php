<?php

namespace App\Http\Requests\Admin\Catalogo;

use App\Models\Atributo;
use App\Models\ValorAtributo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarValorAtributoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalogo.atributos.gestionar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $atributo = $this->route('atributo');
        $valor = $this->route('valor');

        return [
            'valor' => ['required', 'string', 'max:80'],
            'slug' => [
                ...ReglasCatalogo::slug(100),
                Rule::unique('valores_atributo', 'slug')
                    ->where('atributo_id', $atributo instanceof Atributo ? $atributo->id : 0)
                    ->ignore($valor instanceof ValorAtributo ? $valor->id : null),
            ],
            'color_hex' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }

    /**
     * @return array{valor: string, slug: string|null, color_hex: string|null, orden: int}
     */
    public function datos(): array
    {
        return [
            'valor' => $this->string('valor')->trim()->toString(),
            'slug' => $this->filled('slug') ? $this->string('slug')->toString() : null,
            'color_hex' => $this->filled('color_hex') ? $this->string('color_hex')->toString() : null,
            'orden' => $this->integer('orden'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...ReglasCatalogo::mensajes(), 'color_hex.regex' => 'Usa un color hexadecimal de 6 dígitos, p. ej. #1A2B3C.'];
    }
}
