<?php

namespace App\Http\Controllers\Admin\Maquinaria;

use App\Actions\Maquinaria\CambiarEstadoMaquina;
use App\Actions\Maquinaria\EvaluarAlertasMantenimiento;
use App\Enums\EstadoAlertaMantenimiento;
use App\Enums\EstadoEmpleado;
use App\Enums\EstadoMaquina;
use App\Enums\TipoDocumentoMaquina;
use App\Enums\TipoMantenimiento;
use App\Enums\TipoRefaccion;
use App\Enums\TipoResultado;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Maquinaria\GuardarMaquinaRequest;
use App\Models\AlertaMantenimiento;
use App\Models\Almacen;
use App\Models\ArticuloInventario;
use App\Models\CategoriaFinanciera;
use App\Models\DocumentoMaquina;
use App\Models\Empleado;
use App\Models\MantenimientoMaquina;
use App\Models\Maquina;
use App\Models\PlanMantenimiento;
use App\Models\RefaccionMaquina;
use App\Models\RegistroUsoMaquina;
use App\Models\TipoMaquina;
use App\Models\User;
use App\Support\Decimal;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Máquinas: listado, alta/edición, ficha (uso, mantenimientos, planes, alertas, documentos, refacciones) y estado.
 * Los costos de la máquina solo se exponen a quien la administra o consulta costos de producción.
 */
class MaquinaController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('maquinaria.maquinas.consultar');

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', Rule::enum(EstadoMaquina::class)],
            'tipo' => ['nullable', 'integer'],
        ]);

        $maquinas = Maquina::query()
            ->with(['tipo:id,nombre', 'responsable:id,name'])
            ->withCount(['alertas as alertas_abiertas' => fn (Builder $q) => $q->where('estado', EstadoAlertaMantenimiento::Abierta->value)])
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('nombre', 'like', "%{$buscar}%")
                ->orWhere('codigo', 'like', "%{$buscar}%")
                ->orWhere('marca', 'like', "%{$buscar}%")
                ->orWhere('modelo', 'like', "%{$buscar}%")
                ->orWhere('numero_serie', 'like', "%{$buscar}%")))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->when($filtros['tipo'] ?? null, fn (Builder $q, int|string $tipo) => $q->where('tipo_maquina_id', $tipo))
            ->orderBy('codigo')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Maquina $maquina): array => [
                'id' => $maquina->id,
                'codigo' => $maquina->codigo,
                'nombre' => $maquina->nombre,
                'tipo' => $maquina->tipo->nombre,
                'marca_modelo' => trim(($maquina->marca ?? '').' '.($maquina->modelo ?? '')) ?: null,
                'estado' => $maquina->estado->value,
                'estado_etiqueta' => $maquina->estado->etiqueta(),
                'horometro_horas' => $maquina->horometro_horas,
                'responsable' => $maquina->responsable?->name,
                'alertas_abiertas' => (int) $maquina->getAttribute('alertas_abiertas'),
            ]);

        return Inertia::render('admin/maquinaria/maquinas/Index', [
            'maquinas' => $maquinas,
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'estado' => $filtros['estado'] ?? '',
                'tipo' => (string) ($filtros['tipo'] ?? ''),
            ],
            'opciones' => [
                'estados' => EstadoMaquina::opciones(),
                'tipos' => $this->opcionesTipos(),
            ],
            'puedeAdministrar' => $request->user()?->can('maquinaria.maquinas.administrar') ?? false,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('maquinaria.maquinas.administrar');

        return Inertia::render('admin/maquinaria/maquinas/Formulario', [
            'maquina' => null,
            'opciones' => $this->opcionesFormulario(),
        ]);
    }

    public function store(GuardarMaquinaRequest $request): RedirectResponse
    {
        $maquina = new Maquina([...$request->datosMaquina(), 'creado_por' => $request->user()?->id]);
        $maquina->estado = EstadoMaquina::Operativa;
        $maquina->horometro_horas = $maquina->horometro_inicial_horas;
        $maquina->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Máquina {$maquina->codigo} registrada."]);

        return to_route('admin.maquinaria.maquinas.show', $maquina);
    }

    public function show(Request $request, Maquina $maquina): Response
    {
        Gate::authorize('maquinaria.maquinas.consultar');

        /** @var User $usuario */
        $usuario = $request->user();
        $verCostos = $usuario->can('produccion.costos.consultar') || $usuario->can('maquinaria.maquinas.administrar');
        $verMantenimientos = $usuario->can('maquinaria.mantenimientos.consultar') || $usuario->can('maquinaria.mantenimientos.registrar');
        $verCostosMantenimiento = $verCostos || $usuario->can('maquinaria.mantenimientos.registrar');
        $gestionaDocumentos = $usuario->can('maquinaria.documentos.gestionar');

        $maquina->load(['tipo', 'almacen', 'responsable', 'empleadoResponsable:id,nombres,apellidos']);

        $usos = $maquina->usos()->with('registrador:id,name')->latest('inicio')->latest('id')
            ->paginate(15, pageName: 'pagina_usos')->withQueryString()
            ->through(fn (RegistroUsoMaquina $uso): array => [
                'id' => $uso->id,
                'inicio' => Formato::fechaHora($uso->inicio),
                'fin' => Formato::fechaHora($uso->fin),
                'minutos' => $uso->minutos,
                'fuente' => $uso->fuente->etiqueta(),
                'notas' => $uso->notas,
                'registrado_por' => $uso->registrador?->name,
                'anulado' => $uso->anulado_en !== null,
                'motivo_anulacion' => $uso->motivo_anulacion,
            ]);

        return Inertia::render('admin/maquinaria/maquinas/Detalle', [
            'maquina' => [
                ...$this->datosMaquina($maquina, $verCostos),
                'tipo' => $maquina->tipo->nombre,
                'almacen' => $maquina->almacen?->nombre,
                'responsable' => $maquina->responsable?->name,
                'empleado_responsable' => $maquina->empleadoResponsable?->nombre_completo,
                'estado_etiqueta' => $maquina->estado->etiqueta(),
                'disponible' => $maquina->estaDisponible(),
                'garantia_vigente' => $maquina->garantia_hasta !== null ? $maquina->garantia_hasta->endOfDay()->isFuture() : null,
                'depreciacion_por_hora' => $verCostos ? $this->depreciacionPorHora($maquina) : null,
            ],
            'usos' => $usos,
            'mantenimientos' => $verMantenimientos ? $maquina->mantenimientos()->latest('id')->limit(50)->get()
                ->map(fn (MantenimientoMaquina $m): array => MantenimientoController::presentar($m, $verCostosMantenimiento)) : null,
            'planes' => $maquina->planes()->orderByDesc('activo')->orderBy('descripcion')->get()
                ->map(fn (PlanMantenimiento $plan): array => $this->presentarPlan($plan, $maquina)),
            'alertas' => $verMantenimientos ? $maquina->alertas()->where('estado', EstadoAlertaMantenimiento::Abierta->value)->latest('id')->get()
                ->map(fn (AlertaMantenimiento $a): array => [
                    'id' => $a->id,
                    'plan_mantenimiento_id' => $a->plan_mantenimiento_id,
                    'mensaje' => $a->mensaje,
                    'motivo' => $a->motivo->etiqueta(),
                    'generada_en' => Formato::fechaHora($a->generada_en),
                ]) : null,
            'documentos' => $maquina->documentos()->latest('id')->get()
                ->map(fn (DocumentoMaquina $d): array => [
                    'id' => $d->id,
                    'tipo' => $d->tipo->value,
                    'tipo_etiqueta' => $d->tipo->etiqueta(),
                    'nombre' => $d->nombre,
                    'nombre_original' => $d->nombre_original,
                    'tamano_bytes' => $d->tamano_bytes,
                    'fecha' => Formato::fechaHora($d->created_at),
                    'puede_descargar' => $usuario->can('descargar', $d),
                ]),
            'refacciones' => $maquina->refacciones()->with(['articulo.material', 'articulo.variante.producto'])->orderByDesc('activo')->orderBy('nombre')->get()
                ->map(fn (RefaccionMaquina $r): array => [
                    'id' => $r->id,
                    'tipo' => $r->tipo->value,
                    'tipo_etiqueta' => $r->tipo->etiqueta(),
                    'nombre' => $r->nombre,
                    'numero_parte' => $r->numero_parte,
                    'articulo_inventario_id' => $r->articulo_inventario_id,
                    'articulo' => $r->articulo?->nombreVisible(),
                    'notas' => $r->notas,
                    'activo' => $r->activo,
                ]),
            'opciones' => [
                'estados' => EstadoMaquina::opciones(),
                'tiposDocumento' => TipoDocumentoMaquina::opciones(),
                'tiposRefaccion' => TipoRefaccion::opciones(),
                'tiposMantenimiento' => TipoMantenimiento::opciones(),
                'articulos' => $usuario->can('maquinaria.maquinas.administrar') ? $this->opcionesArticulos() : [],
            ],
            'permisos' => [
                'administrar' => $usuario->can('maquinaria.maquinas.administrar'),
                'registrar' => $usuario->can('maquinaria.mantenimientos.registrar'),
                'verMantenimientos' => $verMantenimientos,
                'gestionarDocumentos' => $gestionaDocumentos,
                'verCostos' => $verCostos,
                'registrarCuentaPorPagar' => $usuario->can('finanzas.gastos.registrar'),
            ],
            'categoriasGasto' => $usuario->can('finanzas.gastos.registrar') ? CategoriaFinanciera::query()
                ->where('activa', true)
                ->whereIn('tipo_resultado', array_map(fn (TipoResultado $t): string => $t->value, TipoResultado::registrablesComoGasto()))
                ->orderBy('nombre')->get(['id', 'nombre', 'clave'])
                ->map(fn (CategoriaFinanciera $c): array => ['valor' => (string) $c->id, 'etiqueta' => $c->nombre, 'clave' => $c->clave])->values()->all() : [],
        ]);
    }

    public function edit(Maquina $maquina): Response
    {
        Gate::authorize('maquinaria.maquinas.administrar');

        return Inertia::render('admin/maquinaria/maquinas/Formulario', [
            'maquina' => $this->datosMaquina($maquina, true),
            'opciones' => $this->opcionesFormulario(),
        ]);
    }

    public function update(GuardarMaquinaRequest $request, Maquina $maquina, EvaluarAlertasMantenimiento $alertas): RedirectResponse
    {
        if ($maquina->estado === EstadoMaquina::Baja) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Una máquina dada de baja no se edita.']);

            return to_route('admin.maquinaria.maquinas.show', $maquina);
        }

        $datos = $request->datosMaquina();
        $diferenciaInicial = Decimal::restar((string) $datos['horometro_inicial_horas'], $maquina->horometro_inicial_horas);
        $maquina->fill($datos);
        $maquina->horometro_horas = Decimal::sumar($maquina->horometro_horas, $diferenciaInicial);
        $maquina->save();
        $alertas->paraMaquina($maquina);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Máquina actualizada.']);

        return to_route('admin.maquinaria.maquinas.show', $maquina);
    }

    public function cambiarEstado(Request $request, Maquina $maquina, CambiarEstadoMaquina $accion): RedirectResponse
    {
        Gate::authorize('maquinaria.maquinas.administrar');

        $datos = $request->validate([
            'estado' => ['required', Rule::enum(EstadoMaquina::class)],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $destino = EstadoMaquina::from($datos['estado']);
        $accion->ejecutar($maquina, $destino, $datos['motivo'], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Estado cambiado a «{$destino->etiqueta()}»."]);

        return to_route('admin.maquinaria.maquinas.show', $maquina);
    }

    /**
     * @return array<string, mixed>
     */
    private function datosMaquina(Maquina $maquina, bool $verCostos): array
    {
        return [
            'id' => $maquina->id,
            'codigo' => $maquina->codigo,
            'nombre' => $maquina->nombre,
            'tipo_maquina_id' => $maquina->tipo_maquina_id,
            'marca' => $maquina->marca,
            'modelo' => $maquina->modelo,
            'numero_serie' => $maquina->numero_serie,
            'fecha_adquisicion' => $maquina->fecha_adquisicion?->toDateString(),
            'garantia_hasta' => $maquina->garantia_hasta?->toDateString(),
            'almacen_id' => $maquina->almacen_id,
            'ubicacion' => $maquina->ubicacion,
            'usuario_id' => $maquina->usuario_id,
            'empleado_id' => $maquina->empleado_id,
            'estado' => $maquina->estado->value,
            'horometro_inicial_horas' => $maquina->horometro_inicial_horas,
            'horometro_horas' => $maquina->horometro_horas,
            'vida_util_horas' => $maquina->vida_util_horas,
            'potencia_watts' => $maquina->potencia_watts,
            'factor_uso_potencia' => $maquina->factor_uso_potencia,
            'notas' => $maquina->notas,
            'costo_adquisicion_centavos' => $verCostos ? $maquina->costo_adquisicion_centavos : null,
            'valor_residual_centavos' => $verCostos ? $maquina->valor_residual_centavos : null,
            'costo_operativo_centavos_por_hora' => $verCostos ? $maquina->costo_operativo_centavos_por_hora : null,
        ];
    }

    private function depreciacionPorHora(Maquina $maquina): ?string
    {
        if ($maquina->costo_adquisicion_centavos === null || $maquina->vida_util_horas === null || ! Decimal::esPositivo($maquina->vida_util_horas)) {
            return null;
        }

        return Decimal::dividir((string) max(0, $maquina->costo_adquisicion_centavos - ($maquina->valor_residual_centavos ?? 0)), $maquina->vida_util_horas);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentarPlan(PlanMantenimiento $plan, Maquina $maquina): array
    {
        $horasDesde = Decimal::restar($maquina->horometro_horas, $plan->horometro_base_horas);

        return [
            'id' => $plan->id,
            'descripcion' => $plan->descripcion,
            'cada_horas' => $plan->cada_horas,
            'cada_dias' => $plan->cada_dias,
            'aviso_anticipado_porcentaje' => $plan->aviso_anticipado_porcentaje,
            'activo' => $plan->activo,
            'horas_desde_ultimo' => $horasDesde,
            'fecha_base' => $plan->fecha_base->format('d/m/Y'),
            'proxima_fecha' => $plan->cada_dias !== null ? $plan->fecha_base->copy()->addDays($plan->cada_dias)->format('d/m/Y') : null,
            'proximas_horas' => $plan->cada_horas !== null ? Decimal::sumar($plan->horometro_base_horas, $plan->cada_horas) : null,
        ];
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    private function opcionesTipos(bool $soloActivos = false): array
    {
        return array_values(TipoMaquina::query()
            ->when($soloActivos, fn (Builder $q) => $q->where('activo', true))
            ->orderBy('nombre')
            ->get(['id', 'nombre'])
            ->map(fn (TipoMaquina $tipo): array => ['valor' => (string) $tipo->id, 'etiqueta' => $tipo->nombre])
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function opcionesFormulario(): array
    {
        return [
            'tipos' => $this->opcionesTipos(true),
            'almacenes' => Almacen::query()->where('activo', true)->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (Almacen $a): array => ['valor' => (string) $a->id, 'etiqueta' => $a->nombre])->values()->all(),
            'responsables' => User::query()->where('activo', true)->orderBy('name')->get(['id', 'name'])
                ->filter(fn (User $u): bool => $u->can('erp.acceder'))
                ->map(fn (User $u): array => ['valor' => (string) $u->id, 'etiqueta' => $u->name])->values()->all(),
            'empleados' => Empleado::query()->where('estado', EstadoEmpleado::Activo->value)->orderBy('nombres')->get(['id', 'nombres', 'apellidos'])
                ->map(fn (Empleado $e): array => ['valor' => (string) $e->id, 'etiqueta' => $e->nombre_completo])->values()->all(),
        ];
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    private function opcionesArticulos(): array
    {
        return array_values(ArticuloInventario::query()
            ->where('activo', true)
            ->vigentes()
            ->with(['material', 'variante.producto'])
            ->limit(500)
            ->get()
            ->map(fn (ArticuloInventario $a): array => ['valor' => (string) $a->id, 'etiqueta' => $a->nombreVisible()])
            ->sortBy('etiqueta')
            ->all());
    }
}
