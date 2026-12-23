<?php

namespace App\Http\Controllers\Admin\Produccion;

use App\Actions\Produccion\CrearOrdenProduccion;
use App\Actions\Produccion\GestionarOrdenesProduccion;
use App\Http\Controllers\Controller;
use App\Models\Maquina;
use App\Models\OrdenProduccion;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Transiciones del ciclo de vida de una OP (PRODUCTION.md §3). Cada acción exige su permiso; la Action valida el
 * estado, las existencias y la disponibilidad de máquinas.
 */
class CicloOrdenProduccionController extends Controller
{
    public function __construct(private readonly GestionarOrdenesProduccion $ordenes) {}

    public function planificar(Request $request, OrdenProduccion $orden): RedirectResponse
    {
        Gate::authorize('produccion.ordenes.planificar');
        $this->ordenes->planificar($orden, $this->usuario($request));

        return $this->listo('Orden planificada: receta y costo estándar congelados.');
    }

    public function liberar(Request $request, OrdenProduccion $orden): RedirectResponse
    {
        Gate::authorize('produccion.ordenes.planificar');
        $this->ordenes->liberar($orden, $this->usuario($request));

        return $this->listo('Orden liberada a la cola de producción.');
    }

    public function asignarMaquina(Request $request, OrdenProduccion $orden): RedirectResponse
    {
        Gate::authorize('produccion.ordenes.planificar');
        $datos = $request->validate(['maquina_id' => ['required', 'integer', 'exists:maquinas,id']]);
        $this->ordenes->asignarMaquina($orden, Maquina::query()->findOrFail((int) $datos['maquina_id']), $this->usuario($request));

        return $this->listo('Máquina asignada.');
    }

    public function iniciar(Request $request, OrdenProduccion $orden): RedirectResponse
    {
        Gate::authorize('produccion.ordenes.ejecutar');
        $this->ordenes->iniciar($orden, $this->usuario($request));

        return $this->listo('Orden iniciada: material consumido del almacén.');
    }

    public function pausar(Request $request, OrdenProduccion $orden): RedirectResponse
    {
        Gate::authorize('produccion.ordenes.ejecutar');
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        $this->ordenes->pausar($orden, $datos['motivo'], $this->usuario($request));

        return $this->listo('Orden en pausa.');
    }

    public function reanudar(Request $request, OrdenProduccion $orden): RedirectResponse
    {
        Gate::authorize('produccion.ordenes.ejecutar');
        $this->ordenes->reanudar($orden, $this->usuario($request));

        return $this->listo('Orden reanudada.');
    }

    public function consumoReal(Request $request, OrdenProduccion $orden): RedirectResponse
    {
        Gate::authorize('produccion.ordenes.ejecutar');
        $this->ordenes->registrarConsumoReal($orden, $this->cantidades($request, 'consumos'), $this->usuario($request));

        return $this->listo('Consumo real registrado.');
    }

    public function controlCalidad(Request $request, OrdenProduccion $orden): RedirectResponse
    {
        Gate::authorize('produccion.ordenes.ejecutar');
        $datos = $request->validate(['cantidad_producida' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:9999999999']]);
        $this->ordenes->enviarAControlCalidad($orden, Decimal::normalizar((string) $datos['cantidad_producida']), $this->cantidades($request, 'consumos'), $this->usuario($request));

        return $this->listo('Orden enviada a control de calidad.');
    }

    public function terminar(Request $request, OrdenProduccion $orden): RedirectResponse
    {
        Gate::authorize('produccion.ordenes.ejecutar');
        $datos = $request->validate([
            'cantidad_aprobada' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:9999999999'],
            'motivo_rechazo' => ['nullable', 'string', 'min:3', 'max:500'],
        ]);
        $terminada = $this->ordenes->terminar($orden, Decimal::normalizar((string) $datos['cantidad_aprobada']), $this->usuario($request), $datos['motivo_rechazo'] ?? null);

        return $this->listo("Orden {$terminada->estado->etiqueta()}: producto terminado registrado en el almacén.");
    }

    public function cancelar(Request $request, OrdenProduccion $orden): RedirectResponse
    {
        if (! $request->user()?->canAny(['produccion.ordenes.cancelar', 'produccion.ordenes.cancelar_en_proceso'])) {
            abort(403);
        }

        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']]);
        $this->ordenes->cancelar($orden, $datos['motivo'], $this->usuario($request), $this->cantidades($request, 'recuperable'));

        return $this->listo('Orden cancelada.');
    }

    public function dividir(Request $request, OrdenProduccion $orden, CrearOrdenProduccion $crear): RedirectResponse
    {
        Gate::authorize('produccion.ordenes.dividir');
        $datos = $request->validate(['cantidad' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:9999999999']]);
        $division = $crear->dividir($orden, Decimal::normalizar((string) $datos['cantidad']), $this->usuario($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => "División {$division->folio} creada."]);

        return to_route('admin.produccion.ordenes.show', $division);
    }

    public function retrabajo(Request $request, OrdenProduccion $orden, CrearOrdenProduccion $crear): RedirectResponse
    {
        Gate::authorize('produccion.ordenes.planificar');
        $datos = $request->validate(['cantidad' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:9999999999']]);
        $retrabajo = $crear->retrabajo($orden, Decimal::normalizar((string) $datos['cantidad']), $this->usuario($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Orden de retrabajo {$retrabajo->folio} creada."]);

        return to_route('admin.produccion.ordenes.show', $retrabajo);
    }

    /**
     * Cantidades por id de consumo (`campo[consumo_id] = cantidad`), validadas como decimales no negativos.
     *
     * @return array<int, string>
     */
    private function cantidades(Request $request, string $campo): array
    {
        $datos = $request->validate([
            $campo => ['nullable', 'array', 'max:200'],
            "{$campo}.*" => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:9999999999'],
        ]);
        $cantidades = [];

        foreach ($datos[$campo] ?? [] as $consumoId => $valor) {
            if (is_numeric($valor)) {
                $cantidades[(int) $consumoId] = Decimal::normalizar((string) $valor);
            }
        }

        return $cantidades;
    }

    private function usuario(Request $request): User
    {
        /** @var User $usuario */
        $usuario = $request->user();

        return $usuario;
    }

    private function listo(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back();
    }
}
