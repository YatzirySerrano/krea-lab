<?php

namespace App\Http\Requests\Admin\Contenido;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class GuardarPreguntaFrecuenteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('contenido.preguntas.gestionar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'pregunta' => ReglasContenido::textoPlano(300, true),
            'respuesta' => ReglasContenido::textoPlano(5000, true),
            'categoria' => ReglasContenido::textoPlano(80),
            'orden' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'publicada' => ['boolean'],
        ];
    }

    /**
     * @return array{pregunta: string, respuesta: string, categoria: string|null, orden: int, publicada: bool}
     */
    public function datos(): array
    {
        return [
            'pregunta' => $this->string('pregunta')->trim()->toString(),
            'respuesta' => $this->string('respuesta')->trim()->toString(),
            'categoria' => $this->filled('categoria') ? $this->string('categoria')->trim()->toString() : null,
            'orden' => $this->integer('orden'),
            'publicada' => $this->boolean('publicada'),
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
