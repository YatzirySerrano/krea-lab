<?php

namespace App\Http\Controllers\Admin\Maquinaria;

use App\Actions\Maquinaria\GestionarMantenimientos;
use App\Enums\EstadoAlertaMantenimiento;
use App\Http\Controllers\Controller;
use App\Models\AlertaMantenimiento;
use App\Models\User;
use App\Support\Formato;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Alertas preventivas. Se atienden programando/completando un mantenimiento o se descartan con motivo.
 */
class AlertaMantenimientoController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(Gate::any(['maquinaria.mantenimientos.consultar', 'maquinaria.mantenimientos.registrar']), 403);

        $filtros = $request->validate(['estado' => ['nullable', Rule::enum(EstadoAlertaMantenimiento::class)]]);
        $estado = $filtros['estado'] ?? EstadoAlertaMantenimiento::Abierta->value;

        $alertas = AlertaMantenimiento::query()
            ->with(['maquina:id,codigo,nombre', 'plan:id,descripcion', 'atendidaPor:id,name'])
            ->where('estado', $estado)
            ->latest('generada_en')
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (AlertaMantenimiento $a): array => [
                'id' => $a->id,
                'maquina_id' => $a->maquina_id,
                'maquina' => "{$a->maquina->codigo} · {$a->maquina->nombre}",
                'plan_mantenimiento_id' => $a->plan_mantenimiento_id,
                'plan' => $a->plan->descripcion,
                'motivo' => $a->motivo->etiqueta(),
                'mensaje' => $a->mensaje,
                'estado' => $a->estado->value,
                'estado_etiqueta' => $a->estado->etiqueta(),
                'generada_en' => Formato::fechaHora($a->generada_en),
                'atendida_en' => Formato::fechaHora($a->atendida_en),
                'atendida_por' => $a->atendidaPor?->name,
            ]);

        return Inertia::render('admin/maquinaria/alertas/Index', [
            'alertas' => $alertas,
            'filtros' => ['estado' => $estado],
            'opciones' => ['estados' => EstadoAlertaMantenimiento::opciones()],
            'puedeRegistrar' => $request->user()?->can('maquinaria.mantenimientos.registrar') ?? false,
        ]);
    }

    public function descartar(Request $request, AlertaMantenimiento $alerta, GestionarMantenimientos $accion): RedirectResponse
    {
        Gate::authorize('maquinaria.mantenimientos.registrar');

        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        /** @var User $usuario */
        $usuario = $request->user();
        $accion->descartarAlerta($alerta, $datos['motivo'], $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Alerta descartada.']);

        return back();
    }
}
