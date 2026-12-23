<?php

namespace App\Http\Controllers\Admin\Tienda;

use App\Actions\Tienda\ActualizarEnvio;
use App\Enums\EstadoEnvio;
use App\Http\Controllers\Controller;
use App\Models\Envio;
use App\Models\User;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Envíos de pedidos de la tienda: estado, paquetería y guía (visibles para el cliente en su portal).
 */
class EnvioController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('tienda.envios.consultar');
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:80'],
            'estado' => ['nullable', Rule::enum(EstadoEnvio::class)],
        ]);

        $envios = Envio::query()
            ->with('pedido:id,folio,estado,estado_pago,cliente_id', 'pedido.cliente:id,nombre')
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('numero_guia', 'like', "%{$buscar}%")
                ->orWhereHas('pedido', fn (Builder $q) => $q->where('folio', 'like', '%'.mb_strtoupper($buscar).'%'))))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('estado', $estado))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Envio $envio): array => [
                'id' => $envio->id,
                'pedido_id' => $envio->pedido_id,
                'folio' => $envio->pedido->folio,
                'cliente' => $envio->pedido->cliente->nombre ?? '—',
                'pedido_estado' => $envio->pedido->estado->etiqueta(),
                'pago' => $envio->pedido->estado_pago->etiqueta(),
                'metodo' => $envio->nombre_metodo,
                'tipo' => $envio->tipo->value,
                'estado' => $envio->estado->value,
                'estado_etiqueta' => $envio->estado->etiqueta(),
                'transiciones' => array_map(fn (EstadoEnvio $e): array => ['valor' => $e->value, 'etiqueta' => $e->etiqueta()], $envio->estado->transicionesPermitidas()),
                'paqueteria' => $envio->paqueteria,
                'numero_guia' => $envio->numero_guia,
                'url_rastreo' => $envio->url_rastreo,
                'costo_centavos' => $envio->costo_centavos,
                'creado' => Formato::fechaHora($envio->created_at),
            ]);

        return Inertia::render('admin/tienda/envios/Index', [
            'envios' => $envios,
            'filtros' => ['buscar' => $filtros['buscar'] ?? '', 'estado' => $filtros['estado'] ?? ''],
            'estados' => EstadoEnvio::opciones(),
            'puedeGestionar' => $request->user()?->can('tienda.envios.gestionar') ?? false,
        ]);
    }

    public function update(Request $request, Envio $envio, ActualizarEnvio $actualizar): RedirectResponse
    {
        Gate::authorize('tienda.envios.gestionar');
        $datos = $request->validate([
            'estado' => ['required', Rule::enum(EstadoEnvio::class)],
            'paqueteria' => ['nullable', 'string', 'max:80'],
            'numero_guia' => ['nullable', 'string', 'max:80'],
            'url_rastreo' => ['nullable', 'url:https', 'max:500'],
        ]);

        /** @var User $usuario */
        $usuario = $request->user();
        $actualizar->ejecutar($envio, [
            'estado' => EstadoEnvio::from((string) $datos['estado']),
            'paqueteria' => isset($datos['paqueteria']) ? (string) $datos['paqueteria'] : null,
            'numero_guia' => isset($datos['numero_guia']) ? (string) $datos['numero_guia'] : null,
            'url_rastreo' => isset($datos['url_rastreo']) ? (string) $datos['url_rastreo'] : null,
        ], $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Envío actualizado.']);

        return back();
    }
}
