<?php

namespace App\Http\Controllers\Tienda;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tienda\FiltrosCatalogoRequest;
use App\Models\Coleccion;
use App\Services\Contenido\ConstructorSeo;
use App\Services\Contenido\SerializadorMedios;
use App\Services\Tienda\CatalogoPublico;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Catálogo público: listado general, categorías, colecciones y buscador.
 *
 * Los listados con filtros o búsqueda no se indexan; su canónica es la página base.
 *
 * @phpstan-import-type Filtros from CatalogoPublico
 */
class CatalogoController extends Controller
{
    public function __construct(
        private readonly CatalogoPublico $catalogo,
        private readonly ConstructorSeo $seo,
        private readonly SerializadorMedios $medios,
    ) {}

    public function index(FiltrosCatalogoRequest $request): Response
    {
        $migas = [['nombre' => 'Inicio', 'url' => route('home')], ['nombre' => 'Catálogo', 'url' => route('tienda.catalogo')]];

        return $this->listado($request->filtros(), [
            'tipo' => 'catalogo',
            'titulo' => 'Catálogo',
            'descripcion' => null,
            'medio' => null,
            'url' => route('tienda.catalogo'),
        ], $migas);
    }

    public function categoria(FiltrosCatalogoRequest $request, string $slug): Response
    {
        $categoria = $this->catalogo->categoriaVisible($slug);
        abort_if($categoria === null, 404);

        $migas = [['nombre' => 'Inicio', 'url' => route('home')], ['nombre' => 'Catálogo', 'url' => route('tienda.catalogo')]];

        foreach ($this->catalogo->rutaCategoria($categoria) as $nivel) {
            $migas[] = ['nombre' => $nivel->nombre, 'url' => route('tienda.categorias.show', $nivel->slug)];
        }

        return $this->listado([...$request->filtros(), 'categoria' => $categoria->slug], [
            'tipo' => 'categoria',
            'titulo' => $categoria->nombre,
            'descripcion' => $categoria->descripcion,
            'medio' => $this->medios->desdeRutaPublica($categoria->imagen_ruta, $categoria->nombre),
            'url' => route('tienda.categorias.show', $categoria->slug),
            'seoTitulo' => $categoria->seo_titulo,
            'seoDescripcion' => $categoria->seo_descripcion,
        ], $migas);
    }

    public function colecciones(): Response
    {
        $migas = [['nombre' => 'Inicio', 'url' => route('home')], ['nombre' => 'Colecciones', 'url' => route('tienda.colecciones.index')]];

        $colecciones = Coleccion::query()->where('visible', true)->orderBy('orden')->orderBy('nombre')->get()
            ->map(fn (Coleccion $coleccion): array => [
                'id' => $coleccion->id,
                'slug' => $coleccion->slug,
                'nombre' => $coleccion->nombre,
                'descripcion' => $coleccion->descripcion,
                'url' => route('tienda.colecciones.show', $coleccion->slug),
                'medio' => $this->medios->desdeRutaPublica($coleccion->imagen_ruta, $coleccion->nombre),
            ])->values();

        return Inertia::render('tienda/colecciones/Index', [
            'colecciones' => $colecciones,
            'migas' => $migas,
            'seo' => $this->seo->meta('Colecciones', null, route('tienda.colecciones.index'), datosEstructurados: [$this->seo->migas($migas)]),
        ]);
    }

    public function coleccion(FiltrosCatalogoRequest $request, string $slug): Response
    {
        $coleccion = Coleccion::query()->where('slug', $slug)->where('visible', true)->firstOrFail();

        $migas = [
            ['nombre' => 'Inicio', 'url' => route('home')],
            ['nombre' => 'Colecciones', 'url' => route('tienda.colecciones.index')],
            ['nombre' => $coleccion->nombre, 'url' => route('tienda.colecciones.show', $coleccion->slug)],
        ];

        return $this->listado([...$request->filtros(), 'coleccion' => $coleccion->slug], [
            'tipo' => 'coleccion',
            'titulo' => $coleccion->nombre,
            'descripcion' => $coleccion->descripcion,
            'medio' => $this->medios->desdeRutaPublica($coleccion->imagen_ruta, $coleccion->nombre),
            'url' => route('tienda.colecciones.show', $coleccion->slug),
            'seoTitulo' => $coleccion->seo_titulo,
            'seoDescripcion' => $coleccion->seo_descripcion,
        ], $migas);
    }

    public function buscar(FiltrosCatalogoRequest $request): Response
    {
        $filtros = $request->filtros();
        $migas = [['nombre' => 'Inicio', 'url' => route('home')], ['nombre' => 'Búsqueda', 'url' => route('tienda.buscar')]];

        return $this->listado($filtros, [
            'tipo' => 'busqueda',
            'titulo' => $filtros['q'] !== null ? "Resultados para «{$filtros['q']}»" : 'Búsqueda',
            'descripcion' => null,
            'medio' => null,
            'url' => route('tienda.buscar'),
        ], $migas, siempreNoIndexar: true);
    }

    /**
     * @param  Filtros  $filtros
     * @param  array{tipo: string, titulo: string, descripcion: string|null, medio: array<string, mixed>|null, url: string, seoTitulo?: string|null, seoDescripcion?: string|null}  $contexto
     * @param  list<array{nombre: string, url: string}>  $migas
     */
    private function listado(array $filtros, array $contexto, array $migas, bool $siempreNoIndexar = false): Response
    {
        $productos = $this->catalogo->buscar($filtros);
        $conFiltros = $filtros['q'] !== null || $filtros['atributos'] !== [] || $filtros['disponibilidad'] !== null
            || $filtros['precio_min'] !== null || $filtros['precio_max'] !== null || $filtros['personalizable']
            || ($contexto['tipo'] !== 'categoria' && $filtros['categoria'] !== null)
            || ($contexto['tipo'] !== 'coleccion' && $filtros['coleccion'] !== null)
            || $filtros['orden'] !== 'relevancia';

        return Inertia::render('tienda/catalogo/Index', [
            'contexto' => [
                'tipo' => $contexto['tipo'],
                'titulo' => $contexto['titulo'],
                'descripcion' => $contexto['descripcion'],
                'medio' => $contexto['medio'],
                'url' => $contexto['url'],
            ],
            'productos' => $productos,
            'filtros' => $filtros,
            'facetas' => [
                'categorias' => $this->catalogo->arbolCategorias(),
                'colecciones' => $this->catalogo->coleccionesVisibles(),
                'atributos' => $this->catalogo->facetasAtributos(),
            ],
            'migas' => $migas,
            'seo' => $this->seo->meta(
                titulo: $contexto['seoTitulo'] ?? $contexto['titulo'],
                descripcion: $contexto['seoDescripcion'] ?? $contexto['descripcion'],
                canonica: $contexto['url'],
                imagen: $contexto['medio']['url'] ?? null,
                indexable: ! $siempreNoIndexar && ! $conFiltros,
                datosEstructurados: [$this->seo->migas($migas)],
            ),
        ]);
    }
}
