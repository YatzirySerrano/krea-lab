<?php

namespace App\Http\Requests\Admin\Catalogo;

use App\Models\Coleccion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class GuardarColeccionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalogo.colecciones.gestionar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $coleccion = $this->route('coleccion');

        return [
            'nombre' => ['required', 'string', 'max:120'],
            'slug' => [...ReglasCatalogo::slug(140), Rule::unique('colecciones', 'slug')->ignore($coleccion instanceof Coleccion ? $coleccion->id : null)],
            'descripcion' => ReglasCatalogo::textoPlano(2000),
            'orden' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'visible' => ['boolean'],
            'destacada' => ['boolean'],
            'seo_titulo' => ReglasCatalogo::textoPlano(70),
            'seo_descripcion' => ReglasCatalogo::textoPlano(170),
            'imagen' => ReglasCatalogo::imagen(),
            'quitar_imagen' => ['boolean'],
        ];
    }

    /**
     * @return array{nombre: string, slug: string|null, descripcion: string|null, orden: int, visible: bool, destacada: bool, seo_titulo: string|null, seo_descripcion: string|null}
     */
    public function datos(): array
    {
        return [
            'nombre' => $this->string('nombre')->trim()->toString(),
            'slug' => $this->filled('slug') ? $this->string('slug')->toString() : null,
            'descripcion' => $this->filled('descripcion') ? $this->string('descripcion')->toString() : null,
            'orden' => $this->integer('orden'),
            'visible' => $this->boolean('visible', true),
            'destacada' => $this->boolean('destacada'),
            'seo_titulo' => $this->filled('seo_titulo') ? $this->string('seo_titulo')->toString() : null,
            'seo_descripcion' => $this->filled('seo_descripcion') ? $this->string('seo_descripcion')->toString() : null,
        ];
    }

    public function imagen(): ?UploadedFile
    {
        $archivo = $this->file('imagen');

        return $archivo instanceof UploadedFile ? $archivo : null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ReglasCatalogo::mensajes();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['seo_titulo' => 'título SEO', 'seo_descripcion' => 'descripción SEO', 'descripcion' => 'descripción'];
    }
}
