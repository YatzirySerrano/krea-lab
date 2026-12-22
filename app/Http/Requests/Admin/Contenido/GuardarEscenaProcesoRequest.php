<?php

namespace App\Http\Requests\Admin\Contenido;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarEscenaProcesoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('contenido.lineas.gestionar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'palabra' => ReglasContenido::textoPlano(60, true),
            'frase' => ReglasContenido::textoPlano(240, true),
            'archivo_medio_id' => ['nullable', 'integer', Rule::exists('archivos_medios', 'id')],
            'orden' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'visible' => ['boolean'],
        ];
    }

    /**
     * @return array{palabra: string, frase: string, archivo_medio_id: int|null, orden: int, visible: bool}
     */
    public function datos(): array
    {
        return [
            'palabra' => $this->string('palabra')->trim()->toString(),
            'frase' => $this->string('frase')->trim()->toString(),
            'archivo_medio_id' => $this->filled('archivo_medio_id') ? $this->integer('archivo_medio_id') : null,
            'orden' => $this->integer('orden'),
            'visible' => $this->boolean('visible', true),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ReglasContenido::mensajes();
    }
}
