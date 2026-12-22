<?php

namespace App\Http\Requests\Admin\Contenido;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ActualizarMedioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('contenido.medios.gestionar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ReglasMetadatosMedio::reglas();
    }

    /**
     * @return array{texto_alternativo: string|null, es_decorativa: bool, foco_x: int, foco_y: int, credito: string|null, licencia: string|null}
     */
    public function metadatos(): array
    {
        return ReglasMetadatosMedio::datos($this);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...ReglasContenido::mensajes(), ...ReglasMetadatosMedio::mensajes()];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ReglasMetadatosMedio::atributos();
    }
}
