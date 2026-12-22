<?php

namespace App\Http\Controllers\Admin\Contenido;

use App\Actions\Contenido\PublicarPagina;
use App\Enums\EstadoPagina;
use App\Enums\SuperficieSeccion;
use App\Enums\TipoPagina;
use App\Enums\TipoSeccion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Contenido\GuardarPaginaRequest;
use App\Http\Requests\Admin\Contenido\GuardarSeoPaginaRequest;
use App\Models\ArchivoMedio;
use App\Models\CategoriaProducto;
use App\Models\Coleccion;
use App\Models\LineaNegocio;
use App\Models\PaginaContenido;
use App\Models\Producto;
use App\Models\SeccionContenido;
use App\Models\User;
use App\Services\Contenido\SerializadorContenido;
use App\Services\Contenido\SerializadorMedios;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Páginas del sitio: listado, datos generales, SEO, publicación, aprobación legal y vista previa del borrador.
 */
class PaginaController extends Controller
{
    public function __construct(
        private readonly PublicarPagina $publicacion,
        private readonly SerializadorContenido $serializador,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('contenido.paginas.consultar');

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'tipo' => ['nullable', Rule::enum(TipoPagina::class)],
        ]);

        $paginas = PaginaContenido::query()
            ->withCount('secciones')
            ->when($filtros['buscar'] ?? null, fn (Builder $consulta, string $buscar) => $consulta->where(fn (Builder $q) => $q->where('titulo', 'like', "%{$buscar}%")->orWhere('slug', 'like', "%{$buscar}%")))
            ->when($filtros['tipo'] ?? null, fn (Builder $consulta, string $tipo) => $consulta->where('tipo', $tipo))
            ->orderByRaw("CASE tipo WHEN 'inicio' THEN 0 WHEN 'servicio' THEN 1 WHEN 'institucional' THEN 2 ELSE 3 END")
            ->orderBy('titulo')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (PaginaContenido $pagina): array => [
                'id' => $pagina->id,
                'titulo' => $pagina->titulo,
                'slug' => $pagina->slug,
                'tipo' => $pagina->tipo->value,
                'tipoEtiqueta' => $pagina->tipo->etiqueta(),
                'estado' => $pagina->estado->value,
                'publicada' => $pagina->estaPublicada(),
                'pendienteAprobacion' => $pagina->requiere_aprobacion_legal && $pagina->pendienteAprobacion(),
                'cambiosSinPublicar' => $this->tieneCambiosSinPublicar($pagina),
                'secciones' => (int) $pagina->getAttribute('secciones_count'),
                'actualizadaEn' => Formato::fechaHora($pagina->updated_at),
                'url' => $pagina->estaPublicada() ? $this->serializador->urlPublica($pagina) : null,
            ]);

        return Inertia::render('admin/contenido/paginas/Index', [
            'paginas' => $paginas,
            'filtros' => ['buscar' => $filtros['buscar'] ?? '', 'tipo' => $filtros['tipo'] ?? ''],
            'puedeEditar' => $request->user()?->can('contenido.paginas.editar') ?? false,
            'tipos' => array_values(array_filter(TipoPagina::opciones(), fn (array $opcion): bool => $opcion['valor'] !== TipoPagina::Inicio->value)),
        ]);
    }

    public function store(GuardarPaginaRequest $request): RedirectResponse
    {
        $datos = $request->datos();

        $pagina = PaginaContenido::query()->create([
            'titulo' => $datos['titulo'],
            'slug' => $datos['slug'],
            'tipo' => $datos['tipo'],
            'requiere_aprobacion_legal' => $datos['requiere_aprobacion_legal'],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Página «{$pagina->titulo}» creada en borrador."]);

        return to_route('admin.contenido.paginas.edit', $pagina);
    }

    public function edit(Request $request, PaginaContenido $pagina, SerializadorMedios $medios): Response
    {
        Gate::authorize('contenido.paginas.consultar');

        /** @var User $usuario */
        $usuario = $request->user();
        $pagina->load(['secciones', 'aprobador:id,name']);

        return Inertia::render('admin/contenido/paginas/Editor', [
            'pagina' => [
                'id' => $pagina->id,
                'titulo' => $pagina->titulo,
                'slug' => $pagina->slug,
                'tipo' => $pagina->tipo->value,
                'tipoEtiqueta' => $pagina->tipo->etiqueta(),
                'estado' => $pagina->estado->value,
                'publicada' => $pagina->estaPublicada(),
                'url' => $pagina->estaPublicada() ? $this->serializador->urlPublica($pagina) : null,
                'publicadaEn' => Formato::fechaHora($pagina->publicada_en),
                'cambiosSinPublicar' => $this->tieneCambiosSinPublicar($pagina),
                'requiereAprobacionLegal' => $pagina->requiere_aprobacion_legal,
                'pendienteAprobacion' => $pagina->requiere_aprobacion_legal && $pagina->pendienteAprobacion(),
                'aprobadaEn' => Formato::fechaHora($pagina->aprobada_en),
                'aprobadaPor' => $pagina->aprobador?->name,
                'seo' => [
                    'seo_titulo' => $pagina->seo_titulo,
                    'seo_descripcion' => $pagina->seo_descripcion,
                    'seo_imagen_id' => $pagina->seo_imagen_id,
                    'seo_canonica' => $pagina->seo_canonica,
                    'indexable' => $pagina->indexable,
                ],
                'secciones' => $pagina->secciones->map(fn (SeccionContenido $seccion): array => [
                    'id' => $seccion->id,
                    'tipo' => $seccion->tipo->value,
                    'tipoEtiqueta' => $seccion->tipo->etiqueta(),
                    'variante' => $seccion->variante,
                    'ancla' => $seccion->ancla,
                    'superficie' => $seccion->superficie->value,
                    'efectos' => $seccion->efectos,
                    'datos' => $seccion->datos,
                    'visible' => $seccion->visible,
                ])->values(),
            ],
            'tiposSeccion' => TipoSeccion::opciones(),
            'superficies' => SuperficieSeccion::opciones(),
            'opciones' => Inertia::defer(fn (): array => $this->opcionesEditor($medios)),
            'permisos' => [
                'editar' => $usuario->can('contenido.paginas.editar'),
                'publicar' => $usuario->can('contenido.paginas.publicar'),
                'aprobarLegal' => $usuario->can('contenido.legales.aprobar'),
                'seo' => $usuario->can('contenido.seo.gestionar'),
            ],
        ]);
    }

    public function update(GuardarPaginaRequest $request, PaginaContenido $pagina): RedirectResponse
    {
        $datos = $request->datos();

        if ($pagina->tipo === TipoPagina::Inicio) {
            $pagina->update(['titulo' => $datos['titulo']]);
        } else {
            $pagina->update([
                'titulo' => $datos['titulo'],
                'slug' => $datos['slug'] ?? $pagina->slug,
                'tipo' => $datos['tipo'] ?? $pagina->tipo,
                'requiere_aprobacion_legal' => $datos['requiere_aprobacion_legal'],
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Datos de la página guardados.']);

        return back();
    }

    public function seo(GuardarSeoPaginaRequest $request, PaginaContenido $pagina): RedirectResponse
    {
        $pagina->update($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'SEO de la página guardado.']);

        return back();
    }

    public function publicar(Request $request, PaginaContenido $pagina): RedirectResponse
    {
        Gate::authorize('contenido.paginas.publicar');

        /** @var User $usuario */
        $usuario = $request->user();
        $this->publicacion->publicar($pagina, $usuario);
        $pagina->refresh();

        Inertia::flash('toast', ['type' => 'success', 'message' => $pagina->pendienteAprobacion()
            ? 'Página publicada. Se mostrará con aviso y sin indexar hasta su aprobación legal.'
            : 'Página publicada.']);

        return back();
    }

    public function despublicar(PaginaContenido $pagina): RedirectResponse
    {
        Gate::authorize('contenido.paginas.publicar');

        $this->publicacion->despublicar($pagina);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Página retirada del sitio.']);

        return back();
    }

    public function aprobar(Request $request, PaginaContenido $pagina): RedirectResponse
    {
        Gate::authorize('contenido.legales.aprobar');

        /** @var User $usuario */
        $usuario = $request->user();
        $this->publicacion->aprobarLegal($pagina, $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Versión publicada aprobada.']);

        return back();
    }

    /**
     * Vista previa autenticada del borrador con el layout de la tienda; nunca indexable.
     */
    public function vistaPrevia(PaginaContenido $pagina): Response
    {
        Gate::authorize('contenido.paginas.consultar');

        return Inertia::render($pagina->tipo === TipoPagina::Inicio ? 'tienda/Inicio' : 'tienda/Pagina', [
            'pagina' => $this->serializador->pagina($pagina, vistaPrevia: true),
            'vistaPrevia' => true,
            'migas' => [],
        ]);
    }

    public function destroy(PaginaContenido $pagina): RedirectResponse
    {
        Gate::authorize('contenido.paginas.editar');

        if ($pagina->tipo === TipoPagina::Inicio || $pagina->estado === EstadoPagina::Publicada || $pagina->publicada_en !== null) {
            throw ValidationException::withMessages(['pagina' => 'Solo se eliminan páginas que nunca se publicaron (y nunca la de inicio). Despublícala para retirarla del sitio.']);
        }

        if (LineaNegocio::query()->where('pagina_contenido_id', $pagina->id)->exists()) {
            throw ValidationException::withMessages(['pagina' => 'La página está vinculada a una línea de negocio.']);
        }

        $pagina->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Página eliminada.']);

        return to_route('admin.contenido.paginas.index');
    }

    /**
     * Medios recientes para los selectores del ERP (con miniatura).
     *
     * @return list<array{id: int, tipo: string, nombre: string, alt: string|null, miniatura: string|null}>
     */
    public static function opcionesMedios(SerializadorMedios $medios): array
    {
        $opciones = [];

        foreach (ArchivoMedio::query()->latest('id')->limit(300)->get() as $medio) {
            $serializado = $medios->desdeArchivo($medio);
            $opciones[] = [
                'id' => $medio->id,
                'tipo' => $medio->tipo->value,
                'nombre' => $medio->nombre_original,
                'alt' => $medio->texto_alternativo,
                'miniatura' => $serializado['tipo'] === 'imagen' ? $serializado['url'] : $serializado['poster'],
            ];
        }

        return $opciones;
    }

    private function tieneCambiosSinPublicar(PaginaContenido $pagina): bool
    {
        return $pagina->huella_publicada === null
            || SerializadorContenido::huella($this->serializador->instantanea($pagina)) !== $pagina->huella_publicada;
    }

    /**
     * Opciones de referencia para los formularios de secciones (cargadas en diferido).
     *
     * @return array<string, mixed>
     */
    private function opcionesEditor(SerializadorMedios $medios): array
    {
        return [
            'medios' => self::opcionesMedios($medios),
            'colecciones' => Coleccion::query()->orderBy('nombre')->get(['id', 'nombre'])->map(fn (Coleccion $c): array => ['id' => $c->id, 'nombre' => $c->nombre])->values(),
            'categorias' => CategoriaProducto::query()->orderBy('nombre')->get(['id', 'nombre'])->map(fn (CategoriaProducto $c): array => ['id' => $c->id, 'nombre' => $c->nombre])->values(),
            'productos' => Producto::query()->where('estado', '!=', 'archivado')->orderBy('nombre')->limit(500)->get(['id', 'nombre', 'estado'])->map(fn (Producto $p): array => ['id' => $p->id, 'nombre' => $p->nombre, 'estado' => $p->estado->etiqueta()])->values(),
        ];
    }
}
