<?php

namespace App\Http\Requests\Admin\Catalogo;

use App\Models\CategoriaProducto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class GuardarCategoriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catalogo.categorias.gestionar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $categoria = $this->route('categoria');

        return [
            'nombre' => ['required', 'string', 'max:120'],
            'slug' => [...ReglasCatalogo::slug(140), Rule::unique('categorias_productos', 'slug')->ignore($categoria instanceof CategoriaProducto ? $categoria->id : null)],
            'categoria_padre_id' => ['nullable', 'integer', Rule::exists('categorias_productos', 'id')->whereNull('deleted_at')],
            'descripcion' => ReglasCatalogo::textoPlano(2000),
            'orden' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'visible' => ['boolean'],
            'seo_titulo' => ReglasCatalogo::textoPlano(70),
            'seo_descripcion' => ReglasCatalogo::textoPlano(170),
            'imagen' => ReglasCatalogo::imagen(),
            'quitar_imagen' => ['boolean'],
        ];
    }

    /**
     * @return array{nombre: string, slug: string|null, categoria_padre_id: int|null, descripcion: string|null, orden: int, visible: bool, seo_titulo: string|null, seo_descripcion: string|null}
     */
    public function datos(): array
    {
        return [
            'nombre' => $this->string('nombre')->trim()->toString(),
            'slug' => $this->filled('slug') ? $this->string('slug')->toString() : null,
            'categoria_padre_id' => $this->filled('categoria_padre_id') ? $this->integer('categoria_padre_id') : null,
            'descripcion' => $this->filled('descripcion') ? $this->string('descripcion')->toString() : null,
            'orden' => $this->integer('orden'),
            'visible' => $this->boolean('visible', true),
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
        return ['categoria_padre_id' => 'categoría padre', 'seo_titulo' => 'título SEO', 'seo_descripcion' => 'descripción SEO', 'descripcion' => 'descripción'];
    }
}
