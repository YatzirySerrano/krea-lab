<?php

namespace App\Http\Requests\Admin\Contenido;

use App\Enums\TipoPagina;
use App\Models\LineaNegocio;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarLineaNegocioRequest extends FormRequest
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
        $linea = $this->route('linea');

        return [
            'titulo' => ReglasContenido::textoPlano(120, true),
            'slug' => [...ReglasContenido::slug(140), Rule::unique('lineas_negocio', 'slug')->ignore($linea instanceof LineaNegocio ? $linea->id : null)],
            'resumen' => ReglasContenido::textoPlano(300, true),
            'descripcion' => ReglasContenido::textoPlano(3000),
            'archivo_medio_id' => ['nullable', 'integer', Rule::exists('archivos_medios', 'id')],
            'pagina_contenido_id' => ['nullable', 'integer', Rule::exists('paginas_contenido', 'id')->where('tipo', TipoPagina::Servicio->value)],
            'categoria_producto_id' => ['nullable', 'integer', Rule::exists('categorias_productos', 'id')->whereNull('deleted_at')],
            'coleccion_id' => ['nullable', 'integer', Rule::exists('colecciones', 'id')->whereNull('deleted_at')],
            'orden' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'visible' => ['boolean'],
            'disponible' => ['boolean'],
            'publicada' => ['boolean'],
        ];
    }

    /**
     * @return array{titulo: string, slug: string|null, resumen: string, descripcion: string|null, archivo_medio_id: int|null, pagina_contenido_id: int|null, categoria_producto_id: int|null, coleccion_id: int|null, orden: int, visible: bool, disponible: bool, publicada: bool}
     */
    public function datos(): array
    {
        $entero = fn (string $campo): ?int => $this->filled($campo) ? $this->integer($campo) : null;

        return [
            'titulo' => $this->string('titulo')->trim()->toString(),
            'slug' => $this->filled('slug') ? $this->string('slug')->toString() : null,
            'resumen' => $this->string('resumen')->trim()->toString(),
            'descripcion' => $this->filled('descripcion') ? $this->string('descripcion')->trim()->toString() : null,
            'archivo_medio_id' => $entero('archivo_medio_id'),
            'pagina_contenido_id' => $entero('pagina_contenido_id'),
            'categoria_producto_id' => $entero('categoria_producto_id'),
            'coleccion_id' => $entero('coleccion_id'),
            'orden' => $this->integer('orden'),
            'visible' => $this->boolean('visible', true),
            'disponible' => $this->boolean('disponible'),
            'publicada' => $this->boolean('publicada'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...ReglasContenido::mensajes(), 'pagina_contenido_id.exists' => 'Elige una página de tipo servicio.'];
    }
}
