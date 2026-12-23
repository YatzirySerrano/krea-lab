<?php

namespace App\Http\Controllers\Admin\Maquinaria;

use App\Actions\Maquinaria\GestionarMantenimientos;
use App\Enums\EstadoAlertaMantenimiento;
use App\Enums\EstadoMantenimiento;
use App\Enums\TipoMantenimiento;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Maquinaria\CompletarMantenimientoRequest;
use App\Http\Requests\Admin\Maquinaria\ProgramarMantenimientoRequest;
use App\Models\AlertaMantenimiento;
use App\Models\CategoriaFinanciera;
use App\Models\MantenimientoMaquina;
use App\Models\Maquina;
use App\Models\User;
use App\Support\Decimal;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Mantenimientos programados (listado y calendario mensual), incidencias e inicio/cierre/cancelación.
 */
class MantenimientoController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(Gate::any(['maquinaria.mantenimientos.consultar', 'maquinaria.mantenimientos.registrar']), 403);

        /** @var User $usuario */
        $usuario = $request->user();
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', Rule::enum(EstadoMantenimiento::class)],
            'tipo' => ['nullable', Rule::enum(TipoMantenimiento::class)],
            'mes' => ['nullable', 'date_format:Y-m'],
        ]);

        $mes = isset($filtros['mes']) ? Carbon::createFromFormat('Y-m-d', $filtros['mes'].'-01') : now(Formato::zonaHoraria());
        $inicioMes = ($mes ?? now())->copy()->startOfMonth();
        $finMes = $inicioMes->copy()->endOfMonth();
        $verCostos = $usuario->can('produccion.costos.consultar') || $usuario->can('maquinaria.mantenimientos.registrar');

        $mantenimientos = MantenimientoMaquina::query()
            ->with('maquina:id,codigo,nombre')
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('titulo', 'like', "%{$buscar}%")
                ->orWhereHas('maquina', fn (Builder $m) => $m->where('nombre', 'like', "%{$buscar}%")->orWhere('codigo', 'like', "%{$buscar}%"))))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->when($filtros['tipo'] ?? null, fn (Builder $q, string $tipo) => $q->where('tipo', $tipo))
            ->orderByRaw('CASE WHEN estado IN (?, ?) THEN 0 ELSE 1 END', [EstadoMantenimiento::EnProceso->value, EstadoMantenimiento::Programado->value])
            ->orderBy('programado_para')
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (MantenimientoMaquina $m): array => self::presentar($m, $verCostos));

        $calendario = MantenimientoMaquina::query()
            ->with('maquina:id,codigo,nombre')
            ->whereBetween('programado_para', [$inicioMes->toDateString(), $finMes->toDateString()])
            ->where('estado', '!=', EstadoMantenimiento::Cancelado->value)
            ->orderBy('programado_para')
            ->get()
            ->map(fn (MantenimientoMaquina $m): array => [
                'id' => $m->id,
                'fecha' => $m->programado_para?->toDateString(),
                'titulo' => $m->titulo,
                'maquina' => $m->maquina->codigo,
                'maquina_id' => $m->maquina_id,
                'estado' => $m->estado->value,
                'tipo' => $m->tipo->value,
            ]);

        return Inertia::render('admin/maquinaria/mantenimientos/Index', [
            'mantenimientos' => $mantenimientos,
            'calendario' => ['mes' => $inicioMes->format('Y-m'), 'eventos' => $calendario],
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'estado' => $filtros['estado'] ?? '',
                'tipo' => $filtros['tipo'] ?? '',
                'mes' => $inicioMes->format('Y-m'),
            ],
            'opciones' => ['estados' => EstadoMantenimiento::opciones(), 'tipos' => TipoMantenimiento::opciones()],
            'alertasAbiertas' => AlertaMantenimiento::query()->where('estado', EstadoAlertaMantenimiento::Abierta->value)->count(),
            'puedeRegistrar' => $usuario->can('maquinaria.mantenimientos.registrar'),
        ]);
    }

    public function store(ProgramarMantenimientoRequest $request, Maquina $maquina, GestionarMantenimientos $accion): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $alertaId = $request->validated('alerta_id');
        $alerta = is_numeric($alertaId)
            ? AlertaMantenimiento::query()->where('maquina_id', $maquina->id)->whereKey($alertaId)->firstOrFail()
            : null;

        /** @var array{tipo: string, titulo: string, descripcion?: string|null, programado_para?: string|null, plan_mantenimiento_id?: int|null, proveedor_servicio?: string|null, notas?: string|null} $datos */
        $datos = $request->safe()->except('alerta_id');
        $accion->programar($maquina, $datos, $usuario, $alerta);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mantenimiento programado.']);

        return back();
    }

    public function incidencia(Request $request, Maquina $maquina, GestionarMantenimientos $accion): RedirectResponse
    {
        Gate::authorize('maquinaria.mantenimientos.registrar');

        $datos = $request->validate([
            'titulo' => ['required', 'string', 'max:160'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'deja_fuera_servicio' => ['boolean'],
        ]);

        /** @var User $usuario */
        $usuario = $request->user();
        $accion->reportarIncidencia($maquina, [
            'titulo' => $datos['titulo'],
            'descripcion' => $datos['descripcion'] ?? null,
            'deja_fuera_servicio' => (bool) ($datos['deja_fuera_servicio'] ?? false),
        ], $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Incidencia registrada como mantenimiento correctivo.']);

        return back();
    }

    public function iniciar(Request $request, MantenimientoMaquina $mantenimiento, GestionarMantenimientos $accion): RedirectResponse
    {
        Gate::authorize('maquinaria.mantenimientos.registrar');

        /** @var User $usuario */
        $usuario = $request->user();
        $accion->iniciar($mantenimiento, $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mantenimiento iniciado; la máquina queda no disponible.']);

        return back();
    }

    public function completar(CompletarMantenimientoRequest $request, MantenimientoMaquina $mantenimiento, GestionarMantenimientos $accion): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $cuentaPorPagar = $request->cuentaPorPagar();

        if ($cuentaPorPagar !== null) {
            Gate::authorize('finanzas.gastos.registrar');
        }

        $completado = $accion->completar($mantenimiento, $request->datos(), $usuario, $cuentaPorPagar);
        $mensaje = $completado->documento_saldo_id !== null ? 'Mantenimiento completado; cuenta por pagar registrada.' : 'Mantenimiento completado.';
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back();
    }

    /**
     * Cuenta por pagar del costo de servicio de un mantenimiento ya completado (idempotente).
     */
    public function cuentaPorPagar(Request $request, MantenimientoMaquina $mantenimiento, GestionarMantenimientos $accion): RedirectResponse
    {
        Gate::authorize('maquinaria.mantenimientos.registrar');
        Gate::authorize('finanzas.gastos.registrar');

        $datos = $request->validate([
            'categoria_financiera_id' => ['required', 'integer', Rule::exists('categorias_financieras', 'id')->where('activa', true)],
            'impuesto' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'fecha_vencimiento' => ['nullable', 'date_format:Y-m-d'],
        ]);
        /** @var User $usuario */
        $usuario = $request->user();
        $impuesto = isset($datos['impuesto']) ? Decimal::redondearEntero(Decimal::multiplicar(Decimal::normalizar((string) $datos['impuesto'], 2), '100', 2)) : 0;

        $accion->registrarCuentaPorPagar($mantenimiento, CategoriaFinanciera::query()->findOrFail((int) $datos['categoria_financiera_id']), $impuesto, $usuario, $datos['fecha_vencimiento'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cuenta por pagar registrada.']);

        return back();
    }

    public function cancelar(Request $request, MantenimientoMaquina $mantenimiento, GestionarMantenimientos $accion): RedirectResponse
    {
        Gate::authorize('maquinaria.mantenimientos.registrar');

        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        /** @var User $usuario */
        $usuario = $request->user();
        $accion->cancelar($mantenimiento, $datos['motivo'], $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mantenimiento cancelado.']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentar(MantenimientoMaquina $m, bool $verCostos): array
    {
        return [
            'id' => $m->id,
            'maquina_id' => $m->maquina_id,
            'maquina' => $m->relationLoaded('maquina') ? "{$m->maquina->codigo} · {$m->maquina->nombre}" : null,
            'tipo' => $m->tipo->value,
            'tipo_etiqueta' => $m->tipo->etiqueta(),
            'estado' => $m->estado->value,
            'estado_etiqueta' => $m->estado->etiqueta(),
            'es_incidencia' => $m->es_incidencia,
            'titulo' => $m->titulo,
            'descripcion' => $m->descripcion,
            'programado_para' => $m->programado_para?->format('d/m/Y'),
            'inicio' => Formato::fechaHora($m->inicio),
            'fin' => Formato::fechaHora($m->fin),
            'horometro_horas' => $m->horometro_horas,
            'proveedor_servicio' => $m->proveedor_servicio,
            'refacciones_usadas' => $m->refacciones_usadas,
            'notas' => $m->notas,
            'motivo_cancelacion' => $m->motivo_cancelacion,
            'costo_refacciones_centavos' => $verCostos ? $m->costo_refacciones_centavos : null,
            'costo_servicio_centavos' => $verCostos ? $m->costo_servicio_centavos : null,
            'tiene_cuenta_por_pagar' => $m->documento_saldo_id !== null,
        ];
    }
}
