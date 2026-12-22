<?php

namespace App\Http\Controllers\Admin\Personal;

use App\Actions\Personal\RegistrarAsistencia;
use App\Http\Controllers\Admin\Personal\Concerns\PresentaPersonal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Personal\RegistrarAsistenciaRequest;
use App\Models\Departamento;
use App\Models\Empleado;
use App\Models\RegistroAsistencia;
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
 * Registro manual de asistencia (entradas y salidas). Sin dispositivos ni integraciones.
 */
class AsistenciaController extends Controller
{
    use PresentaPersonal;

    public function __construct(private readonly RegistrarAsistencia $asistencia) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', RegistroAsistencia::class);

        $hoy = CarbonImmutable::now(Formato::zonaHoraria())->toDateString();

        /** @var array{desde?: string|null, hasta?: string|null, empleado?: string|null, departamento?: string|null} $filtros */
        $filtros = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'empleado' => ['nullable', 'integer'],
            'departamento' => ['nullable', 'integer'],
        ]);

        $desde = $filtros['desde'] ?? CarbonImmutable::parse($hoy)->subDays(6)->toDateString();
        $hasta = $filtros['hasta'] ?? $hoy;

        $registros = RegistroAsistencia::query()
            ->with('empleado:id,numero_empleado,nombres,apellidos,departamento_id')
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->when($filtros['empleado'] ?? null, fn (Builder $q, $id) => $q->where('empleado_id', (int) $id))
            ->when($filtros['departamento'] ?? null, fn (Builder $q, $id) => $q->whereHas('empleado', fn (Builder $q) => $q->where('departamento_id', (int) $id)))
            ->latest('entrada_en')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (RegistroAsistencia $registro): array => self::fila($registro, conEmpleado: true));

        return Inertia::render('admin/personal/asistencia/Index', [
            'registros' => $registros,
            'abiertos' => RegistroAsistencia::query()
                ->with('empleado:id,numero_empleado,nombres,apellidos')
                ->whereNull('salida_en')
                ->latest('entrada_en')
                ->limit(100)
                ->get()
                ->map(fn (RegistroAsistencia $registro): array => self::fila($registro, conEmpleado: true))
                ->values(),
            'filtros' => [
                'desde' => $desde,
                'hasta' => $hasta,
                'empleado' => (string) ($filtros['empleado'] ?? ''),
                'departamento' => (string) ($filtros['departamento'] ?? ''),
            ],
            'opciones' => [
                'empleados' => $this->opcionesEmpleados(),
                'departamentos' => Departamento::query()->orderBy('nombre')->get(['id', 'nombre'])
                    ->map(fn (Departamento $d): array => ['valor' => (string) $d->id, 'etiqueta' => $d->nombre])->values(),
            ],
            'ahoraLocal' => CarbonImmutable::now(Formato::zonaHoraria())->format('Y-m-d\TH:i'),
            'puedeRegistrar' => $request->user()?->can('create', RegistroAsistencia::class) ?? false,
        ]);
    }

    public function store(RegistrarAsistenciaRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $empleado = Empleado::query()->findOrFail($request->integer('empleado_id'));

        $this->asistencia->registrar(
            $empleado,
            $request->string('entrada')->toString(),
            $request->filled('salida') ? $request->string('salida')->toString() : null,
            $request->filled('notas') ? $request->string('notas')->trim()->toString() : null,
            $actor,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Asistencia registrada.']);

        return back();
    }

    public function salida(Request $request, RegistroAsistencia $registro): RedirectResponse
    {
        Gate::authorize('update', $registro);

        $datos = $request->validate(['salida' => ['required', 'date_format:Y-m-d\TH:i']]);
        $this->asistencia->registrarSalida($registro, (string) $datos['salida']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Salida registrada.']);

        return back();
    }

    public function update(RegistrarAsistenciaRequest $request, RegistroAsistencia $registro): RedirectResponse
    {
        $this->asistencia->corregir(
            $registro,
            $request->string('entrada')->toString(),
            $request->filled('salida') ? $request->string('salida')->toString() : null,
            $request->string('notas')->trim()->toString(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Registro corregido.']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    public static function fila(RegistroAsistencia $registro, bool $conEmpleado = false): array
    {
        $zona = Formato::zonaHoraria();
        $entrada = $registro->entrada_en->setTimezone($zona);
        $salida = $registro->salida_en?->setTimezone($zona);

        return [
            'id' => $registro->id,
            'fecha' => $registro->fecha->format('d/m/Y'),
            'entrada' => $entrada->format('H:i'),
            // Si la salida cae en otro día comercial se muestra con fecha.
            'salida' => $salida === null ? null : $salida->format($salida->isSameDay($entrada) ? 'H:i' : 'd/m/Y H:i'),
            'entrada_local' => $entrada->format('Y-m-d\TH:i'),
            'salida_local' => $salida?->format('Y-m-d\TH:i'),
            'minutos' => $registro->minutosTrabajados(),
            'origen' => $registro->origen->value,
            'origen_etiqueta' => $registro->origen->etiqueta(),
            'notas' => $registro->notas,
            'empleado' => $conEmpleado ? [
                'id' => $registro->empleado->id,
                'numero_empleado' => $registro->empleado->numero_empleado,
                'nombre' => $registro->empleado->nombre_completo,
            ] : null,
        ];
    }
}
