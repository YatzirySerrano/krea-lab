<?php

namespace App\Http\Middleware;

use App\Models\LineaCarrito;
use App\Services\Tienda\ResolutorCarrito;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prop compartida `carritoEncabezado` ({url, piezas}) para el encabezado de la tienda. No crea carritos; si el usuario
 * acaba de iniciar sesión con un carrito de invitado, la resolución lo fusiona con el suyo.
 */
class CompartirCarrito
{
    public function __construct(private readonly ResolutorCarrito $resolutor) {}

    public function handle(Request $request, Closure $next): Response
    {
        Inertia::share('carritoEncabezado', function () use ($request): array {
            $carrito = $this->resolutor->actual($request);

            return [
                'url' => route('tienda.carrito.index'),
                'piezas' => $carrito === null ? 0 : (int) LineaCarrito::query()->where('carrito_id', $carrito->id)->sum('cantidad'),
            ];
        });

        return $next($request);
    }
}
