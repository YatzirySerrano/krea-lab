<?php

namespace App\Http\Controllers\Admin\Personal;

use App\Actions\Personal\GestionarArchivosPersonal;
use App\Actions\Personal\GestionarEmpleados;
use App\Enums\EstadoActividadEmpleado;
use App\Enums\EstadoEmpleado;
use App\Enums\PeriodicidadPago;
use App\Enums\TipoAusencia;
use App\Enums\TipoContratoEmpleado;
use App\Enums\TipoDocumentoEmpleado;
use App\Http\Controllers\Admin\Personal\Concerns\PresentaPersonal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Personal\DarBajaEmpleadoRequest;
use App\Http\Requests\Admin\Personal\GuardarEmpleadoRequest;
use App\Models\ActividadEmpleado;
use App\Models\CompensacionEmpleado;
use App\Models\ContratoEmpleado;
use App\Models\Departamento;
use App\Models\DocumentoEmpleado;
use App\Models\Empleado;
use App\Models\HorarioTrabajo;
use App\Models\IncidenciaEmpleado;
use App\Models\Puesto;
use App\Models\RegistroAsistencia;
use App\Models\RegistroAuditoria;
use App\Models\SolicitudAusencia;
use App\Models\TipoIncidencia;
use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Directorio y ficha de empleados. Los datos sensibles, el expediente y los sueldos solo viajan en las props
 * cuando el actor tiene el permiso correspondiente; los datos personales se cargan bajo demanda y su consulta se audita.
 */
class EmpleadoController extends Controller
{
    use PresentaPersonal;

    public function __construct(
        private readonly GestionarEmpleados $empleados,
        private readonly RegistradorAuditoria $auditoria,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Empleado::class);

        /** @var array{buscar?: string|null, departamento?: string|null, puesto?: string|null, estado?: string|null} $filtros */
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'departamento' => ['nullable', 'integer'],
            'puesto' => ['nullable', 'integer'],
            'estado' => ['nullable', 'in:activo,baja'],
        ]);

        $empleados = Empleado::query()
            ->with(['departamento:id,nombre', 'puesto:id,nombre', 'jefe:id,nombres,apellidos', 'usuario:id,email'])
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(
                fn (Builder $q) => $q->where('nombres', 'like', "%{$buscar}%")
                    ->orWhere('apellidos', 'like', "%{$buscar}%")
                    ->orWhere('numero_empleado', 'like', '%'.mb_strtoupper($buscar).'%')
                    ->orWhere('correo_laboral', 'like', "%{$buscar}%"),
            ))
            ->when($filtros['departamento'] ?? null, fn (Builder $q, $id) => $q->where('departamento_id', (int) $id))
            ->when($filtros['puesto'] ?? null, fn (Builder $q, $id) => $q->where('puesto_id', (int) $id))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->orderBy('apellidos')
            ->orderBy('nombres')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Empleado $empleado): array => [
                'id' => $empleado->id,
                'numero_empleado' => $empleado->numero_empleado,
                'nombre' => $empleado->nombre_completo,
                'correo_laboral' => $empleado->correo_laboral,
                'telefono_laboral' => $empleado->telefono_laboral,
                'departamento' => $empleado->departamento?->nombre,
                'puesto' => $empleado->puesto?->nombre,
                'jefe' => $empleado->jefe?->nombre_completo,
                'tiene_cuenta' => $empleado->usuario_id !== null,
                'fecha_ingreso' => $this->fecha($empleado->fecha_ingreso),
                'estado' => $empleado->estado->value,
                'estado_etiqueta' => $empleado->estado->etiqueta(),
            ]);

        return Inertia::render('admin/personal/empleados/Index', [
            'empleados' => $empleados,
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? '',
                'departamento' => (string) ($filtros['departamento'] ?? ''),
                'puesto' => (string) ($filtros['puesto'] ?? ''),
                'estado' => $filtros['estado'] ?? '',
            ],
            'opciones' => [
                'departamentos' => Departamento::query()->orderBy('nombre')->get(['id', 'nombre'])
                    ->map(fn (Departamento $d): array => ['valor' => (string) $d->id, 'etiqueta' => $d->nombre])->values(),
                'puestos' => Puesto::query()->orderBy('nombre')->get(['id', 'nombre'])
                    ->map(fn (Puesto $p): array => ['valor' => (string) $p->id, 'etiqueta' => $p->nombre])->values(),
                'estados' => EstadoEmpleado::opciones(),
            ],
            'puedeCrear' => $request->user()?->can('create', Empleado::class) ?? false,
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Empleado::class);

        return Inertia::render('admin/personal/empleados/Formulario', [
            'empleado' => null,
            'datosSensibles' => null,
            ...$this->opcionesFormulario(null),
            'puedeCapturarDatosSensibles' => $request->user()?->can('personal.datos_sensibles.consultar') ?? false,
        ]);
    }

    public function store(GuardarEmpleadoRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $empleado = $this->empleados->crear($request->datos(), $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Empleado {$empleado->numero_empleado} dado de alta."]);

        return to_route('admin.personal.empleados.show', $empleado);
    }

    public function show(Request $request, Empleado $empleado): Response
    {
        Gate::authorize('view', $empleado);

        /** @var User $actor */
        $actor = $request->user();
        $empleado->load(['departamento:id,nombre', 'puesto:id,nombre', 'jefe:id,numero_empleado,nombres,apellidos', 'usuario:id,name,email,activo', 'horario']);

        $permisos = [
            'editar' => $actor->can('update', $empleado),
            'darBaja' => $actor->can('darBaja', $empleado),
            'reactivar' => $actor->can('reactivar', $empleado),
            'verDatosSensibles' => $actor->can('verDatosSensibles', $empleado),
            'verDocumentos' => $actor->can('verDocumentos', $empleado),
            'gestionarDocumentos' => $actor->can('gestionarDocumentos', $empleado),
            'gestionarContratos' => $actor->can('gestionarContratos', $empleado),
            'verCompensaciones' => $actor->can('verCompensaciones', $empleado),
            'gestionarCompensaciones' => $actor->can('gestionarCompensaciones', $empleado),
            'gestionarIncidencias' => $actor->can('gestionarIncidencias', $empleado),
            'gestionarActividades' => $actor->can('gestionarActividades', $empleado),
            'verAsistencia' => $actor->can('viewAny', RegistroAsistencia::class),
            'verAusencias' => $actor->can('viewAny', SolicitudAusencia::class),
            'solicitarAusencia' => $actor->can('create', SolicitudAusencia::class),
            'verAuditoria' => $actor->can('viewAny', RegistroAuditoria::class),
            'desactivarUsuario' => $empleado->usuario !== null && $actor->can('cambiarEstado', $empleado->usuario),
        ];

        return Inertia::render('admin/personal/empleados/Detalle', [
            'empleado' => $this->datosEmpleado($empleado),
            'datosSensibles' => $permisos['verDatosSensibles']
                ? Inertia::optional(fn (): array => $this->datosSensiblesAuditados($empleado, 'ficha'))
                : null,
            'contratos' => $empleado->contratos()->latest('fecha_inicio')->latest('id')->get()
                ->map(fn (ContratoEmpleado $c): array => [
                    'id' => $c->id,
                    'tipo' => $c->tipo->value,
                    'tipo_etiqueta' => $c->tipo->etiqueta(),
                    'fecha_inicio' => $this->fechaIso($c->fecha_inicio),
                    'fecha_fin' => $this->fechaIso($c->fecha_fin),
                    'notas' => $c->notas,
                    'tiene_archivo' => $c->tieneArchivo(),
                    'archivo_nombre' => $permisos['verDocumentos'] ? $c->archivo_nombre_original : null,
                ])->values(),
            'documentos' => $permisos['verDocumentos']
                ? $empleado->documentos()->with('subidoPor:id,name')->latest('id')->get()
                    ->map(fn (DocumentoEmpleado $d): array => [
                        'id' => $d->id,
                        'tipo' => $d->tipo->value,
                        'tipo_etiqueta' => $d->tipo->etiqueta(),
                        'titulo' => $d->titulo,
                        'nombre_original' => $d->nombre_original,
                        'tamano_bytes' => $d->tamano_bytes,
                        'notas' => $d->notas,
                        'subido_por' => $d->subidoPor?->name,
                        'fecha' => Formato::fechaHora($d->created_at),
                    ])->values()
                : null,
            'asistencia' => $permisos['verAsistencia']
                ? $empleado->registrosAsistencia()->latest('entrada_en')->limit(30)->get()
                    ->map(fn (RegistroAsistencia $r): array => AsistenciaController::fila($r))->values()
                : null,
            'ausencias' => $permisos['verAusencias']
                ? $empleado->solicitudesAusencia()->with('aprobador:id,name')->latest('fecha_inicio')->limit(30)->get()
                    ->map(fn (SolicitudAusencia $s): array => SolicitudAusenciaController::fila($s->setRelation('empleado', $empleado), $actor))->values()
                : null,
            'incidencias' => $permisos['gestionarIncidencias']
                ? $empleado->incidencias()->with(['tipo:id,nombre', 'registradaPor:id,name'])->latest('fecha')->latest('id')->get()
                    ->map(fn (IncidenciaEmpleado $i): array => [
                        'id' => $i->id,
                        'tipo' => $i->tipo->nombre,
                        'fecha' => $this->fecha($i->fecha),
                        'descripcion' => $i->descripcion,
                        'registrada_por' => $i->registradaPor?->name,
                    ])->values()
                : null,
            'actividades' => $empleado->actividades()->orderByRaw("case when estado in ('pendiente', 'en_proceso') then 0 else 1 end")->latest('fecha')->latest('id')->limit(50)->get()
                ->map(fn (ActividadEmpleado $a): array => [
                    'id' => $a->id,
                    'titulo' => $a->titulo,
                    'descripcion' => $a->descripcion,
                    'estado' => $a->estado->value,
                    'estado_etiqueta' => $a->estado->etiqueta(),
                    'fecha' => $this->fechaIso($a->fecha),
                    'fecha_limite' => $this->fechaIso($a->fecha_limite),
                    'completada_en' => Formato::fechaHora($a->completada_en),
                ])->values(),
            'compensaciones' => $permisos['verCompensaciones']
                ? $empleado->compensaciones()->with('registradaPor:id,name')->latest('vigente_desde')->get()
                    ->map(fn (CompensacionEmpleado $c): array => [
                        'id' => $c->id,
                        'sueldo_base_centavos' => $c->sueldo_base_centavos,
                        'periodicidad' => $c->periodicidad->value,
                        'periodicidad_etiqueta' => $c->periodicidad->etiqueta(),
                        'vigente_desde' => $this->fecha($c->vigente_desde),
                        'vigente_hasta' => $this->fecha($c->vigente_hasta),
                        'motivo' => $c->motivo,
                        'registrada_por' => $c->registradaPor?->name,
                    ])->values()
                : null,
            'auditoria' => $permisos['verAuditoria']
                ? RegistroAuditoria::query()
                    ->where('entidad_tipo', $empleado->getMorphClass())
                    ->where('entidad_id', (string) $empleado->id)
                    ->latest('id')
                    ->limit(30)
                    ->get()
                    ->map(fn (RegistroAuditoria $r): array => [
                        'id' => $r->id,
                        'fecha' => Formato::fechaHora($r->created_at),
                        'usuario' => $r->usuario_nombre,
                        'accion' => $r->accion,
                        'descripcion' => $r->descripcion,
                        'motivo' => $r->motivo,
                    ])->values()
                : null,
            'opciones' => [
                'tiposContrato' => TipoContratoEmpleado::opciones(),
                'tiposDocumento' => TipoDocumentoEmpleado::opciones(),
                'periodicidades' => PeriodicidadPago::opciones(),
                'tiposAusencia' => TipoAusencia::opciones(),
                'estadosActividad' => EstadoActividadEmpleado::opciones(),
                'tiposIncidencia' => $permisos['gestionarIncidencias']
                    ? TipoIncidencia::query()->where('activo', true)->orderBy('nombre')->get(['id', 'nombre'])
                        ->map(fn (TipoIncidencia $t): array => ['valor' => (string) $t->id, 'etiqueta' => $t->nombre])->values()
                    : [],
                'extensionesArchivo' => GestionarArchivosPersonal::EXTENSIONES,
            ],
            'permisos' => $permisos,
        ]);
    }

    public function edit(Request $request, Empleado $empleado): Response
    {
        Gate::authorize('update', $empleado);

        $puedeSensibles = $request->user()?->can('verDatosSensibles', $empleado) ?? false;

        return Inertia::render('admin/personal/empleados/Formulario', [
            'empleado' => $this->datosEmpleado($empleado),
            'datosSensibles' => $puedeSensibles ? $this->datosSensiblesAuditados($empleado, 'edicion') : null,
            ...$this->opcionesFormulario($empleado),
            'puedeCapturarDatosSensibles' => $puedeSensibles,
        ]);
    }

    public function update(GuardarEmpleadoRequest $request, Empleado $empleado): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->empleados->actualizar($empleado, $request->datos(), $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Empleado actualizado.']);

        return to_route('admin.personal.empleados.show', $empleado);
    }

    public function baja(DarBajaEmpleadoRequest $request, Empleado $empleado): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $this->empleados->darBaja(
            $empleado,
            $request->string('fecha_baja')->toString(),
            $request->string('motivo_baja')->trim()->toString(),
            $actor,
            $request->boolean('desactivar_usuario'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Empleado dado de baja. Su historial se conserva.']);

        return to_route('admin.personal.empleados.show', $empleado);
    }

    public function reactivar(Request $request, Empleado $empleado): RedirectResponse
    {
        Gate::authorize('reactivar', $empleado);

        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:500']]);
        $this->empleados->reactivar($empleado, is_string($datos['motivo'] ?? null) ? $datos['motivo'] : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Empleado reactivado.']);

        return to_route('admin.personal.empleados.show', $empleado);
    }

    /**
     * Datos generales (sin información sensible ni salarial).
     *
     * @return array<string, mixed>
     */
    private function datosEmpleado(Empleado $empleado): array
    {
        return [
            'id' => $empleado->id,
            'numero_empleado' => $empleado->numero_empleado,
            'nombres' => $empleado->nombres,
            'apellidos' => $empleado->apellidos,
            'nombre' => $empleado->nombre_completo,
            'correo_laboral' => $empleado->correo_laboral,
            'telefono_laboral' => $empleado->telefono_laboral,
            'usuario_id' => $empleado->usuario_id,
            'usuario' => $empleado->usuario ? ['id' => $empleado->usuario->id, 'nombre' => $empleado->usuario->name, 'correo' => $empleado->usuario->email, 'activo' => $empleado->usuario->activo] : null,
            'departamento_id' => $empleado->departamento_id,
            'departamento' => $empleado->departamento?->nombre,
            'puesto_id' => $empleado->puesto_id,
            'puesto' => $empleado->puesto?->nombre,
            'jefe_id' => $empleado->jefe_id,
            'jefe' => $empleado->jefe ? $this->resumenEmpleado($empleado->jefe) : null,
            'horario_trabajo_id' => $empleado->horario_trabajo_id,
            'horario' => $empleado->horario ? [
                'id' => $empleado->horario->id,
                'nombre' => $empleado->horario->nombre,
                'dias' => $empleado->horario->dias,
                'minutos_tolerancia' => $empleado->horario->minutos_tolerancia,
            ] : null,
            'fecha_ingreso' => $this->fechaIso($empleado->fecha_ingreso),
            'fecha_baja' => $this->fechaIso($empleado->fecha_baja),
            'motivo_baja' => $empleado->motivo_baja,
            'estado' => $empleado->estado->value,
            'estado_etiqueta' => $empleado->estado->etiqueta(),
        ];
    }

    /**
     * Datos personales descifrados. Cada consulta queda en la bitácora (sin los valores).
     *
     * @return array<string, string|null>
     */
    private function datosSensiblesAuditados(Empleado $empleado, string $origen): array
    {
        $this->auditoria->registrar(
            accion: 'consultar_datos_sensibles',
            modulo: 'personal',
            entidad: $empleado,
            descripcion: "Consulta de datos personales del empleado {$empleado->numero_empleado}",
            contexto: ['pantalla' => $origen],
        );

        $datos = [];

        foreach (Empleado::CAMPOS_SENSIBLES as $campo) {
            $valor = $empleado->getAttribute($campo);
            $datos[$campo] = is_string($valor) ? $valor : null;
        }

        return $datos;
    }

    /**
     * @return array{opciones: array<string, mixed>}
     */
    private function opcionesFormulario(?Empleado $empleado): array
    {
        $usuarios = User::query()
            ->internos()
            ->where(fn (Builder $q) => $q->whereNotIn('id', Empleado::query()->whereNotNull('usuario_id')->select('usuario_id'))
                ->when($empleado?->usuario_id, fn (Builder $q, int $id) => $q->orWhere('id', $id)))
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $u): array => ['valor' => (string) $u->id, 'etiqueta' => "{$u->name} ({$u->email})"])
            ->values();

        return ['opciones' => [
            'departamentos' => Departamento::query()
                ->where(fn (Builder $q) => $q->where('activo', true)->when($empleado?->departamento_id, fn (Builder $q, int $id) => $q->orWhere('id', $id)))
                ->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (Departamento $d): array => ['valor' => (string) $d->id, 'etiqueta' => $d->nombre])->values(),
            'puestos' => Puesto::query()
                ->with('departamento:id,nombre')
                ->where(fn (Builder $q) => $q->where('activo', true)->when($empleado?->puesto_id, fn (Builder $q, int $id) => $q->orWhere('id', $id)))
                ->orderBy('nombre')->get(['id', 'nombre', 'departamento_id'])
                ->map(fn (Puesto $p): array => ['valor' => (string) $p->id, 'etiqueta' => $p->departamento ? "{$p->nombre} · {$p->departamento->nombre}" : $p->nombre, 'departamento_id' => $p->departamento_id])->values(),
            'horarios' => HorarioTrabajo::query()
                ->where(fn (Builder $q) => $q->where('activo', true)->when($empleado?->horario_trabajo_id, fn (Builder $q, int $id) => $q->orWhere('id', $id)))
                ->orderBy('nombre')->get(['id', 'nombre', 'dias'])
                ->map(fn (HorarioTrabajo $h): array => ['valor' => (string) $h->id, 'etiqueta' => $h->nombre])->values(),
            'jefes' => $this->opcionesEmpleados(true, $empleado?->id),
            'usuarios' => $usuarios,
        ]];
    }
}
