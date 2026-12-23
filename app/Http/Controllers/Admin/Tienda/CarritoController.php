<?php

namespace App\Http\Controllers\Admin\Tienda;

use App\Enums\EstadoCarrito;
use App\Enums\EstadoReservaInventario;
use App\Http\Controllers\Controller;
use App\Models\Carrito;
use App\Models\ReservaInventario;
use App\Support\Formato;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Consulta (solo lectura) de carritos activos y reservas de inventario vigentes. No expone datos de contacto de
 * invitados (no existen) ni importes recalculados: solo lo necesario para operar el surtido.
 */
class CarritoController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('tienda.carritos.consultar');

        $carritos = Carrito::query()
            ->with('usuario:id,name')
            ->withCount('lineas')
            ->where('estado', EstadoCarrito::Activo->value)
            ->has('lineas')
            ->orderByDesc('ultima_actividad_en')
            ->paginate(25, pageName: 'pagina_carritos')
            ->withQueryString()
            ->through(fn (Carrito $carrito): array => [
                'id' => $carrito->id,
                'usuario' => $carrito->usuario->name ?? 'Invitado',
                'lineas' => $carrito->lineas_count,
                'piezas' => (int) $carrito->lineas()->sum('cantidad'),
                'actividad' => Formato::fechaHora($carrito->ultima_actividad_en),
            ]);

        $reservas = ReservaInventario::query()
            ->with(['pedido:id,folio', 'articulo.material', 'articulo.variante.producto', 'almacen:id,nombre'])
            ->whereIn('estado', EstadoReservaInventario::vigentes())
            ->orderBy('vence_en')
            ->orderByDesc('id')
            ->paginate(25, pageName: 'pagina_reservas')
            ->withQueryString()
            ->through(fn (ReservaInventario $reserva): array => [
                'id' => $reserva->id,
                'pedido_id' => $reserva->pedido_id,
                'folio' => $reserva->pedido->folio ?? '—',
                'articulo' => $reserva->articulo->nombreVisible(),
                'almacen' => $reserva->almacen->nombre ?? '—',
                'cantidad' => rtrim(rtrim($reserva->cantidad, '0'), '.'),
                'estado' => $reserva->estado->value,
                'estado_etiqueta' => $reserva->estado->etiqueta(),
                'vence' => Formato::fechaHora($reserva->vence_en),
            ]);

        return Inertia::render('admin/tienda/carritos/Index', [
            'carritos' => $carritos,
            'reservas' => $reservas,
        ]);
    }
}
