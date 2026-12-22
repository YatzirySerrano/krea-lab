<?php

namespace App\Http\Requests\Admin\Contenido;

use App\Enums\TipoMultimedia;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * SEO de una página: título, descripción, imagen Open Graph, canónica e indexación.
 */
class GuardarSeoPaginaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('contenido.seo.gestionar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'seo_titulo' => ReglasContenido::textoPlano(70),
            'seo_descripcion' => ReglasContenido::textoPlano(170),
            'seo_imagen_id' => ['nullable', 'integer', Rule::exists('archivos_medios', 'id')->where('tipo', TipoMultimedia::Imagen->value)],
            'seo_canonica' => ['nullable', 'string', 'max:255', 'regex:/^(\/(?!\/)[^\s<>"\']*|https:\/\/[^\s<>"\']+)$/'],
            'indexable' => ['boolean'],
        ];
    }

    /**
     * @return array{seo_titulo: string|null, seo_descripcion: string|null, seo_imagen_id: int|null, seo_canonica: string|null, indexable: bool}
     */
    public function datos(): array
    {
        return [
            'seo_titulo' => $this->filled('seo_titulo') ? $this->string('seo_titulo')->trim()->toString() : null,
            'seo_descripcion' => $this->filled('seo_descripcion') ? $this->string('seo_descripcion')->trim()->toString() : null,
            'seo_imagen_id' => $this->filled('seo_imagen_id') ? $this->integer('seo_imagen_id') : null,
            'seo_canonica' => $this->filled('seo_canonica') ? $this->string('seo_canonica')->trim()->toString() : null,
            'indexable' => $this->boolean('indexable', true),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...ReglasContenido::mensajes(), 'seo_canonica.regex' => 'Usa una ruta interna (/catalogo) o un enlace https completo.'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['seo_titulo' => 'título SEO', 'seo_descripcion' => 'descripción SEO', 'seo_imagen_id' => 'imagen para redes', 'seo_canonica' => 'URL canónica'];
    }
}
