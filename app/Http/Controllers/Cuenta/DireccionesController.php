<?php

namespace App\Http\Controllers\Cuenta;

use App\Actions\Comercial\GestionarClientes;
use App\Actions\Tienda\ClienteDeUsuario;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cuenta\GuardarDireccionRequest;
use App\Models\DireccionCliente;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Direcciones del cliente. Cada dirección se busca dentro del cliente del usuario (404 para las de otro).
 * Borrar es seguro: los pedidos guardan una copia de la dirección de entrega.
 */
class DireccionesController extends Controller
{
    public function __construct(
        private readonly ClienteDeUsuario $clientes,
        private readonly GestionarClientes $gestion,
    ) {}

    public function index(Request $request): Response
    {
        $cliente = $this->clientes->obtener($this->usuario($request));
        $direcciones = $cliente === null ? collect() : $cliente->direcciones()->orderByDesc('es_predeterminada')->orderBy('id')->get();

        return Inertia::render('cuenta/direcciones/Index', [
            'direcciones' => array_values($direcciones->map(fn (DireccionCliente $direccion): array => [
                'id' => $direccion->id,
                ...$direccion->only(['etiqueta', 'destinatario', 'telefono', 'calle', 'numero_exterior', 'numero_interior', 'colonia', 'municipio', 'estado', 'codigo_postal', 'referencias']),
                'predeterminada' => $direccion->es_predeterminada,
            ])->all()),
        ]);
    }

    public function store(GuardarDireccionRequest $request): RedirectResponse
    {
        $cliente = $this->clientes->obtenerOCrear($this->usuario($request));
        $datos = $request->validated();
        $this->gestion->guardarDireccion($cliente, [
            ...$datos,
            'pais' => 'MX',
            'es_predeterminada' => (bool) ($datos['es_predeterminada'] ?? false) || ! $cliente->direcciones()->exists(),
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dirección guardada.']);

        return back();
    }

    public function update(GuardarDireccionRequest $request, int $direccion): RedirectResponse
    {
        $cliente = $this->clientes->obtenerOCrear($this->usuario($request));
        $modelo = $cliente->direcciones()->findOrFail($direccion);
        $this->gestion->guardarDireccion($cliente, [...$request->validated(), 'pais' => 'MX'], $modelo);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dirección actualizada.']);

        return back();
    }

    public function destroy(Request $request, int $direccion): RedirectResponse
    {
        $cliente = $this->clientes->obtener($this->usuario($request));
        abort_if($cliente === null, 404);
        $cliente->direcciones()->findOrFail($direccion)->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dirección eliminada.']);

        return back();
    }

    private function usuario(Request $request): User
    {
        /** @var User $usuario */
        $usuario = $request->user();

        return $usuario;
    }
}
