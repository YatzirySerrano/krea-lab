<?php

namespace App\Http\Controllers\Admin\Personal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Personal\GuardarDepartamentoRequest;
use App\Http\Requests\Admin\Personal\GuardarHorarioTrabajoRequest;
use App\Http\Requests\Admin\Personal\GuardarPuestoRequest;
use App\Http\Requests\Admin\Personal\GuardarTipoIncidenciaRequest;
use App\Models\Departamento;
use App\Models\HorarioTrabajo;
use App\Models\Puesto;
use App\Models\TipoIncidencia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Catálogos administrables del personal: departamentos, puestos, horarios de trabajo y tipos de incidencia.
 * No se eliminan: se desactivan (los registros históricos siguen apuntando a ellos).
 */
class CatalogoPersonalController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('personal.catalogos.gestionar');

        return Inertia::render('admin/personal/catalogos/Index', [
            'departamentos' => Departamento::query()->withCount(['empleados', 'puestos'])->orderBy('nombre')->get()
                ->map(fn (Departamento $d): array => [
                    'id' => $d->id,
                    'nombre' => $d->nombre,
                    'descripcion' => $d->descripcion,
                    'activo' => $d->activo,
                    'empleados' => (int) $d->getAttribute('empleados_count'),
                    'puestos' => (int) $d->getAttribute('puestos_count'),
                ])->values(),
            'puestos' => Puesto::query()->with('departamento:id,nombre')->withCount('empleados')->orderBy('nombre')->get()
                ->map(fn (Puesto $p): array => [
                    'id' => $p->id,
                    'nombre' => $p->nombre,
                    'descripcion' => $p->descripcion,
                    'departamento_id' => $p->departamento_id,
                    'departamento' => $p->departamento?->nombre,
                    'activo' => $p->activo,
                    'empleados' => (int) $p->getAttribute('empleados_count'),
                ])->values(),
            'horarios' => HorarioTrabajo::query()->withCount('empleados')->orderBy('nombre')->get()
                ->map(fn (HorarioTrabajo $h): array => [
                    'id' => $h->id,
                    'nombre' => $h->nombre,
                    'descripcion' => $h->descripcion,
                    'dias' => $h->dias,
                    'resumen' => $h->resumen(),
                    'minutos_tolerancia' => $h->minutos_tolerancia,
                    'activo' => $h->activo,
                    'empleados' => (int) $h->getAttribute('empleados_count'),
                ])->values(),
            'tiposIncidencia' => TipoIncidencia::query()->withCount('incidencias')->orderBy('nombre')->get()
                ->map(fn (TipoIncidencia $t): array => [
                    'id' => $t->id,
                    'nombre' => $t->nombre,
                    'descripcion' => $t->descripcion,
                    'activo' => $t->activo,
                    'incidencias' => (int) $t->getAttribute('incidencias_count'),
                ])->values(),
        ]);
    }

    public function guardarDepartamento(GuardarDepartamentoRequest $request, ?Departamento $departamento = null): RedirectResponse
    {
        ($departamento ?? new Departamento)->fill($request->validated())->save();

        return $this->listo('Departamento guardado.');
    }

    public function guardarPuesto(GuardarPuestoRequest $request, ?Puesto $puesto = null): RedirectResponse
    {
        ($puesto ?? new Puesto)->fill($request->validated())->save();

        return $this->listo('Puesto guardado.');
    }

    public function guardarHorario(GuardarHorarioTrabajoRequest $request, ?HorarioTrabajo $horario = null): RedirectResponse
    {
        ($horario ?? new HorarioTrabajo)->fill([...$request->safe()->except('dias'), 'dias' => $request->dias()])->save();

        return $this->listo('Horario guardado.');
    }

    public function guardarTipoIncidencia(GuardarTipoIncidenciaRequest $request, ?TipoIncidencia $tipo = null): RedirectResponse
    {
        ($tipo ?? new TipoIncidencia)->fill($request->validated())->save();

        return $this->listo('Tipo de incidencia guardado.');
    }

    private function listo(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back();
    }
}
