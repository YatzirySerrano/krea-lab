<?php

namespace App\Http\Controllers\Admin\Produccion;

use App\Enums\EstadoEmpleado;
use App\Enums\EstadoMaquina;
use App\Enums\EstadoOrdenProduccion;
use App\Http\Controllers\Controller;
use App\Models\Empleado;
use App\Models\Maquina;
use App\Models\OrdenProduccion;
use App\Models\User;
use App\Support\Produccion\PresentadorOrdenProduccion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tablero de producción (cola por estado, máquinas ocupadas y en mantenimiento) y pantalla táctil de taller.
 * Ninguna de las dos muestra costos.
 */
class TableroProduccionController extends Controller
{
    /** Estados visibles en el tablero, en orden de flujo. */
    private const array COLUMNAS = [
        EstadoOrdenProduccion::Borrador,
        EstadoOrdenProduccion::Planificada,
        EstadoOrdenProduccion::EnCola,
        EstadoOrdenProduccion::EnProceso,
        EstadoOrdenProduccion::Pausada,
        EstadoOrdenProduccion::ControlCalidad,
    ];

    public function __construct(private readonly PresentadorOrdenProduccion $presentador) {}

    public function index(Request $request): Response
    {
        Gate::authorize('produccion.ordenes.consultar');

        $ordenes = OrdenProduccion::query()
            ->whereIn('estado', array_map(fn (EstadoOrdenProduccion $e): string => $e->value, self::COLUMNAS))
            ->with(['producto:id,nombre', 'variante:id,nombre,sku', 'maquina:id,codigo,nombre', 'pedido:id,folio'])
            ->orderBy('prioridad')->orderByRaw('fecha_compromiso is null')->orderBy('fecha_compromiso')->orderBy('id')
            ->limit(400)
            ->get();

        $ocupadas = [];

        foreach ($ordenes as $orden) {
            if ($orden->estado === EstadoOrdenProduccion::EnProceso && $orden->maquina_id !== null) {
                $ocupadas[$orden->maquina_id] = $orden->folio;
            }
        }

        /** @var User $usuario */
        $usuario = $request->user();

        return Inertia::render('admin/produccion/Tablero', [
            'puedeCrear' => $usuario->can('produccion.ordenes.planificar'),
            'columnas' => array_map(fn (EstadoOrdenProduccion $estado): array => [
                'estado' => $estado->value,
                'etiqueta' => $estado->etiqueta(),
                'ordenes' => $ordenes->where('estado', $estado)->values()->map(fn (OrdenProduccion $orden): array => [
                    'id' => $orden->id,
                    'folio' => $orden->folio,
                    'producto' => $orden->producto->nombre,
                    'variante' => $orden->variante !== null ? ($orden->variante->nombre ?? $orden->variante->sku) : null,
                    'cantidad_planeada' => $orden->cantidad_planeada,
                    'prioridad' => $orden->prioridad,
                    'prioridad_etiqueta' => $orden->etiquetaPrioridad(),
                    'fecha_compromiso' => $orden->fecha_compromiso?->toDateString(),
                    'pedido' => $orden->pedido?->folio,
                    'maquina' => $orden->maquina !== null ? "{$orden->maquina->codigo} · {$orden->maquina->nombre}" : null,
                    'motivo_pausa' => $orden->motivo_pausa,
                ])->all(),
            ], self::COLUMNAS),
            'maquinas' => Maquina::query()->where('estado', '!=', EstadoMaquina::Baja->value)->orderBy('codigo')->get(['id', 'codigo', 'nombre', 'estado'])
                ->map(fn (Maquina $maquina): array => [
                    'id' => $maquina->id,
                    'nombre' => "{$maquina->codigo} · {$maquina->nombre}",
                    'estado' => $maquina->estado->value,
                    'estado_etiqueta' => $maquina->estado->etiqueta(),
                    'orden_en_proceso' => $ocupadas[$maquina->id] ?? null,
                ]),
        ]);
    }

    /**
     * Pantalla de taller para tableta (768 px): órdenes en cola, en proceso o en pausa con acciones grandes.
     */
    public function taller(Request $request): Response
    {
        Gate::authorize('produccion.ordenes.consultar');

        /** @var User $usuario */
        $usuario = $request->user();
        $ordenes = OrdenProduccion::query()
            ->whereIn('estado', [EstadoOrdenProduccion::EnCola->value, EstadoOrdenProduccion::EnProceso->value, EstadoOrdenProduccion::Pausada->value])
            ->orderByRaw("case estado when 'en_proceso' then 0 when 'pausada' then 1 else 2 end")
            ->orderBy('prioridad')->orderBy('id')
            ->limit(60)
            ->get();

        return Inertia::render('admin/produccion/Taller', [
            'ordenes' => $ordenes->map(fn (OrdenProduccion $orden): array => [
                ...$this->presentador->resumen($orden),
                'operaciones' => $this->presentador->operaciones($orden),
            ])->values(),
            'empleados' => Empleado::query()->where('estado', EstadoEmpleado::Activo->value)->orderBy('nombres')->limit(300)->get(['id', 'nombres', 'apellidos'])
                ->map(fn (Empleado $e): array => ['id' => $e->id, 'nombre' => $e->nombre_completo])->values(),
            'puedeEjecutar' => $usuario->can('produccion.ordenes.ejecutar'),
        ]);
    }
}
