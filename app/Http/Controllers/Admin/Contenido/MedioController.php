<?php

namespace App\Http\Controllers\Admin\Contenido;

use App\Actions\Contenido\GestionarMedios;
use App\Enums\TipoMultimedia;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Contenido\ActualizarMedioRequest;
use App\Http\Requests\Admin\Contenido\SubirMedioRequest;
use App\Models\ArchivoMedio;
use App\Models\User;
use App\Services\Contenido\ProcesadorImagenes;
use App\Services\Contenido\SerializadorMedios;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Biblioteca de medios del CMS.
 */
class MedioController extends Controller
{
    public function __construct(
        private readonly GestionarMedios $medios,
        private readonly SerializadorMedios $serializador,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('contenido.medios.gestionar');

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'tipo' => ['nullable', Rule::enum(TipoMultimedia::class)],
        ]);

        $medios = ArchivoMedio::query()
            ->when($filtros['buscar'] ?? null, fn (Builder $consulta, string $buscar) => $consulta->where(fn (Builder $q) => $q->where('nombre_original', 'like', "%{$buscar}%")->orWhere('texto_alternativo', 'like', "%{$buscar}%")))
            ->when($filtros['tipo'] ?? null, fn (Builder $consulta, string $tipo) => $consulta->where('tipo', $tipo))
            ->latest('id')
            ->paginate(40)
            ->withQueryString()
            ->through(fn (ArchivoMedio $medio): array => [
                'id' => $medio->id,
                'tipo' => $medio->tipo->value,
                'nombre' => $medio->nombre_original,
                'mime' => $medio->mime,
                'tamanoBytes' => $medio->tamano_bytes,
                'ancho' => $medio->ancho,
                'alto' => $medio->alto,
                'variantes' => count($medio->variantes ?? []),
                'texto_alternativo' => $medio->texto_alternativo,
                'es_decorativa' => $medio->es_decorativa,
                'foco_x' => $medio->foco_x,
                'foco_y' => $medio->foco_y,
                'credito' => $medio->credito,
                'licencia' => $medio->licencia,
                'medio' => $this->serializador->desdeArchivo($medio),
                'subidoEn' => Formato::fechaHora($medio->created_at),
            ]);

        return Inertia::render('admin/contenido/medios/Index', [
            'medios' => $medios,
            'filtros' => ['buscar' => $filtros['buscar'] ?? '', 'tipo' => $filtros['tipo'] ?? ''],
            'soportaWebp' => ProcesadorImagenes::soportaWebp(),
        ]);
    }

    public function store(SubirMedioRequest $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $this->medios->subir($request->archivo(), $request->poster(), $request->metadatos(), $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Archivo agregado a la biblioteca.']);

        return back();
    }

    public function update(ActualizarMedioRequest $request, ArchivoMedio $medio): RedirectResponse
    {
        $this->medios->actualizar($medio, $request->metadatos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Datos del archivo guardados.']);

        return back();
    }

    public function destroy(ArchivoMedio $medio): RedirectResponse
    {
        Gate::authorize('contenido.medios.gestionar');

        $this->medios->eliminar($medio);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Archivo eliminado.']);

        return back();
    }
}
