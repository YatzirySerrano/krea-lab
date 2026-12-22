<?php

namespace App\Http\Controllers\Admin\Personal;

use App\Actions\Personal\GestionarAusencias;
use App\Enums\EstadoSolicitudAusencia;
use App\Enums\TipoAusencia;
use App\Http\Controllers\Admin\Personal\Concerns\PresentaPersonal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Personal\GuardarSolicitudAusenciaRequest;
use App\Models\Empleado;
use App\Models\SolicitudAusencia;
use App\Models\User;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Solicitudes de vacaciones, permisos y ausencias, con listado y calendario mensual.
 */
class SolicitudAusenciaController extends Controller
{
    use PresentaPersonal;

    public function __construct(private readonly GestionarAusencias $ausencias) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', SolicitudAusencia::class);

        /** @var User $actor */
        $actor = $request->user();

        /** @var array{mes?: string|null, estado?: string|null, tipo?: string|null, empleado?: string|null} $filtros */
        $filtros = $request->validate([
            'mes' => ['nullable', 'date_format:Y-m'],
            'estado' => ['nullable', 'in:'.implode(',', array_column(EstadoSolicitudAusencia::cases(), 'value'))],
            'tipo' => ['nullable', 'in:'.implode(',', array_column(TipoAusencia::cases(), 'value'))],
            'empleado' => ['nullable', 'integer'],
        ]);

        $mes = $filtros['mes'] ?? CarbonImmutable::now(Formato::zonaHoraria())->format('Y-m');
        $inicioMes = CarbonImmutable::createFromFormat('!Y-m', $mes) ?: CarbonImmutable::now()->startOfMonth();
        $finMes = $inicioMes->endOfMonth();

        $base = fn (): Builder => SolicitudAusencia::query()
            ->whereDate('fecha_inicio', '<=', $finMes->toDateString())
            ->whereDate('fecha_fin', '>=', $inicioMes->toDateString())
            ->when($filtros['tipo'] ?? null, fn (Builder $q, string $tipo) => $q->where('tipo', $tipo))
            ->when($filtros['empleado'] ?? null, fn (Builder $q, $id) => $q->where('empleado_id', (int) $id));

        $solicitudes = $base()
            ->with(['empleado:id,numero_empleado,nombres,apellidos,usuario_id', 'aprobador:id,name', 'solicitante:id,name'])
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->orderByRaw("case when estado = 'solicitada' then 0 else 1 end")
            ->orderBy('fecha_inicio')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (SolicitudAusencia $s): array => self::fila($s, $actor, conEmpleado: true));

        $calendario = $base()
            ->with('empleado:id,nombres,apellidos')
            ->whereIn('estado', [EstadoSolicitudAusencia::Solicitada->value, EstadoSolicitudAusencia::Aprobada->value])
            ->orderBy('fecha_inicio')
            ->limit(500)
            ->get()
            ->map(fn (SolicitudAusencia $s): array => [
                'id' => $s->id,
                'empleado' => $s->empleado->nombre_completo,
                'tipo_etiqueta' => $s->tipo->etiqueta(),
                'estado' => $s->estado->value,
                'fecha_inicio' => $s->fecha_inicio->format('Y-m-d'),
                'fecha_fin' => $s->fecha_fin->format('Y-m-d'),
            ])
            ->values();

        return Inertia::render('admin/personal/ausencias/Index', [
            'solicitudes' => $solicitudes,
            'calendario' => $calendario,
            'mes' => $mes,
            'filtros' => [
                'mes' => $mes,
                'estado' => $filtros['estado'] ?? '',
                'tipo' => $filtros['tipo'] ?? '',
                'empleado' => (string) ($filtros['empleado'] ?? ''),
            ],
            'opciones' => [
                'estados' => EstadoSolicitudAusencia::opciones(),
                'tipos' => TipoAusencia::opciones(),
                'empleados' => $this->opcionesEmpleados(false),
                'empleadosActivos' => $this->opcionesEmpleados(),
            ],
            'puedeSolicitar' => $actor->can('create', SolicitudAusencia::class),
        ]);
    }

    public function store(GuardarSolicitudAusenciaRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $empleado = Empleado::query()->findOrFail($request->integer('empleado_id'));

        $this->ausencias->solicitar(
            $empleado,
            $request->enum('tipo', TipoAusencia::class) ?? TipoAusencia::Otra,
            $request->string('fecha_inicio')->toString(),
            $request->string('fecha_fin')->toString(),
            $request->filled('motivo') ? $request->string('motivo')->trim()->toString() : null,
            $actor,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Solicitud registrada. Queda pendiente de aprobación.']);

        return back();
    }

    public function aprobar(Request $request, SolicitudAusencia $solicitud): RedirectResponse
    {
        Gate::authorize('aprobar', $solicitud);

        /** @var User $actor */
        $actor = $request->user();
        $this->ausencias->aprobar($solicitud, $actor, $this->comentario($request, requerido: false));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Solicitud aprobada.']);

        return back();
    }

    public function rechazar(Request $request, SolicitudAusencia $solicitud): RedirectResponse
    {
        Gate::authorize('rechazar', $solicitud);

        /** @var User $actor */
        $actor = $request->user();
        $this->ausencias->rechazar($solicitud, $actor, (string) $this->comentario($request, requerido: true));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Solicitud rechazada.']);

        return back();
    }

    public function cancelar(Request $request, SolicitudAusencia $solicitud): RedirectResponse
    {
        Gate::authorize('cancelar', $solicitud);

        /** @var User $actor */
        $actor = $request->user();
        $this->ausencias->cancelar($solicitud, $actor, $this->comentario($request, requerido: false));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Solicitud cancelada.']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    public static function fila(SolicitudAusencia $solicitud, User $actor, bool $conEmpleado = false): array
    {
        return [
            'id' => $solicitud->id,
            'tipo' => $solicitud->tipo->value,
            'tipo_etiqueta' => $solicitud->tipo->etiqueta(),
            'fecha_inicio' => $solicitud->fecha_inicio->format('d/m/Y'),
            'fecha_fin' => $solicitud->fecha_fin->format('d/m/Y'),
            'dias' => $solicitud->dias,
            'motivo' => $solicitud->motivo,
            'estado' => $solicitud->estado->value,
            'estado_etiqueta' => $solicitud->estado->etiqueta(),
            'aprobador' => $solicitud->aprobador?->name,
            'resuelta_en' => Formato::fechaHora($solicitud->resuelta_en),
            'comentario_resolucion' => $solicitud->comentario_resolucion,
            'empleado' => $conEmpleado ? [
                'id' => $solicitud->empleado->id,
                'numero_empleado' => $solicitud->empleado->numero_empleado,
                'nombre' => $solicitud->empleado->nombre_completo,
            ] : null,
            'acciones' => [
                'aprobar' => $actor->can('aprobar', $solicitud),
                'rechazar' => $actor->can('rechazar', $solicitud),
                'cancelar' => $actor->can('cancelar', $solicitud),
            ],
        ];
    }

    private function comentario(Request $request, bool $requerido): ?string
    {
        $datos = $request->validate([
            'comentario' => [$requerido ? 'required' : 'nullable', 'string', 'max:500'],
        ], attributes: ['comentario' => 'comentario']);

        $comentario = $datos['comentario'] ?? null;

        return is_string($comentario) && trim($comentario) !== '' ? trim($comentario) : null;
    }
}
