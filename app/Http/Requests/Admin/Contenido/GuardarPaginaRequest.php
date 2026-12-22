<?php

namespace App\Http\Requests\Admin\Contenido;

use App\Enums\TipoPagina;
use App\Models\PaginaContenido;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos generales de una página. La página de inicio es única: no se crea ni cambia de tipo desde aquí.
 */
class GuardarPaginaRequest extends FormRequest
{
    /** Slugs que colisionarían con rutas del sistema si algún día se publicaran en la raíz. */
    public const array SLUGS_RESERVADOS = ['admin', 'cuenta', 'login', 'logout', 'register', 'dashboard', 'settings', 'catalogo', 'productos', 'colecciones', 'servicios', 'paginas', 'buscar', 'carrito', 'checkout', 'sitemap', 'robots', 'vista-previa', 'inicio'];

    public function authorize(): bool
    {
        return $this->user()?->can('contenido.paginas.editar') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $pagina = $this->route('pagina');
        $esInicio = $pagina instanceof PaginaContenido && $pagina->tipo === TipoPagina::Inicio;

        return [
            'titulo' => ReglasContenido::textoPlano(160, true),
            'slug' => $esInicio
                ? ['prohibited']
                : [...ReglasContenido::slug(140, true), Rule::notIn(self::SLUGS_RESERVADOS), Rule::unique('paginas_contenido', 'slug')->ignore($pagina instanceof PaginaContenido ? $pagina->id : null)],
            'tipo' => $esInicio
                ? ['prohibited']
                : ['required', Rule::in([TipoPagina::Servicio->value, TipoPagina::Institucional->value, TipoPagina::Legal->value])],
            'requiere_aprobacion_legal' => ['boolean'],
        ];
    }

    /**
     * @return array{titulo: string, slug: string|null, tipo: TipoPagina|null, requiere_aprobacion_legal: bool}
     */
    public function datos(): array
    {
        $tipo = TipoPagina::tryFrom($this->string('tipo')->toString());

        return [
            'titulo' => $this->string('titulo')->trim()->toString(),
            'slug' => $this->filled('slug') ? $this->string('slug')->toString() : null,
            'tipo' => $tipo,
            // Las páginas legales siempre requieren aprobación.
            'requiere_aprobacion_legal' => $tipo === TipoPagina::Legal || $this->boolean('requiere_aprobacion_legal'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...ReglasContenido::mensajes(), 'slug.not_in' => 'Ese identificador está reservado por el sistema.', 'slug.prohibited' => 'La página de inicio conserva su identificador.'];
    }
}
