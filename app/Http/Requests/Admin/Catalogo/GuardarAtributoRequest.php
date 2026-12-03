<?php

namespace App\Http\Requests\Admin\Catalogo;

use App\Enums\TipoAtributo;
use App\Models\Atributo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarAtributoRequest extends FormRequest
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

        return [
            'nombre' => ['required', 'string', 'max:80'],
            'slug' => [...ReglasCatalogo::slug(100), Rule::unique('atributos', 'slug')->ignore($atributo instanceof Atributo ? $atributo->id : null)],
            'tipo' => ['required', Rule::enum(TipoAtributo::class)],
            'orden' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }

    /**
     * @return array{nombre: string, slug: string|null, tipo: TipoAtributo, orden: int}
     */
    public function datos(): array
    {
        return [
            'nombre' => $this->string('nombre')->trim()->toString(),
            'slug' => $this->filled('slug') ? $this->string('slug')->toString() : null,
            'tipo' => $this->enum('tipo', TipoAtributo::class) ?? TipoAtributo::Seleccion,
            'orden' => $this->integer('orden'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ReglasCatalogo::mensajes();
    }
}
