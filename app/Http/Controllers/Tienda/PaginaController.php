<?php

namespace App\Http\Controllers\Tienda;

use App\Enums\TipoPagina;
use App\Http\Controllers\Controller;
use App\Models\PaginaContenido;
use App\Services\Contenido\ConstructorSeo;
use App\Services\Contenido\SerializadorContenido;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Inicio, páginas de servicio e institucionales/legales publicadas desde el CMS.
 */
class PaginaController extends Controller
{
    public function __construct(
        private readonly SerializadorContenido $serializador,
        private readonly ConstructorSeo $seo,
    ) {}

    public function inicio(): Response
    {
        $pagina = PaginaContenido::query()->publicadas()->where('tipo', TipoPagina::Inicio)->first();

        return Inertia::render('tienda/Inicio', [
            'pagina' => $pagina !== null
                ? $this->serializador->pagina($pagina)
                : [
                    'slug' => 'inicio',
                    'titulo' => $this->seo->nombreComercial(),
                    'pendienteAprobacion' => false,
                    'actualizadaEn' => null,
                    'secciones' => [],
                    'seo' => $this->seo->meta(null, null, route('home')),
                ],
            'vistaPrevia' => false,
        ]);
    }

    public function servicio(string $slug): Response
    {
        return $this->mostrar($slug, [TipoPagina::Servicio]);
    }

    public function institucional(string $slug): Response
    {
        return $this->mostrar($slug, [TipoPagina::Institucional, TipoPagina::Legal]);
    }

    /**
     * @param  list<TipoPagina>  $tipos
     */
    private function mostrar(string $slug, array $tipos): Response
    {
        $pagina = PaginaContenido::query()->publicadas()->where('slug', $slug)->whereIn('tipo', $tipos)->firstOrFail();

        $migas = [
            ['nombre' => 'Inicio', 'url' => route('home')],
            ['nombre' => $pagina->titulo, 'url' => $this->serializador->urlPublica($pagina)],
        ];

        return Inertia::render('tienda/Pagina', [
            'pagina' => $this->serializador->pagina($pagina, datosEstructurados: [$this->seo->migas($migas)]),
            'migas' => $migas,
            'vistaPrevia' => false,
        ]);
    }
}
