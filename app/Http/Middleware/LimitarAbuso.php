<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aplica los limitadores de `SeguridadServiceProvider` por nombre de ruta, también a rutas de paquetes (Fortify)
 * que no admiten middleware propio. El login, la 2FA, las passkeys, el webhook, el checkout y el pago tienen su
 * propio `throttle` (docs/SECURITY.md §4).
 *
 * Convención para nuevas exportaciones: nombrar la ruta `….exportar` (o `….exportar.*`) y queda limitada.
 */
class LimitarAbuso
{
    /**
     * Patrón de nombre de ruta → [limitador, métodos a los que aplica].
     *
     * @var array<string, array{0: string, 1: list<string>}>
     */
    private const array LIMITES = [
        'register.store' => ['registro', ['POST']],
        'password.email' => ['recuperacion-contrasena', ['POST']],
        'password.update' => ['recuperacion-contrasena', ['POST']],
        'tienda.buscar' => ['busqueda-publica', ['GET']],
        'tienda.carrito.lineas.*' => ['carrito', ['POST', 'PATCH', 'PUT', 'DELETE']],
        '*.exportar' => ['exportaciones', ['GET', 'POST']],
        '*.exportar.*' => ['exportaciones', ['GET', 'POST']],
    ];

    public function __construct(private readonly ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        foreach (self::LIMITES as $patron => [$limitador, $metodos]) {
            if (in_array($request->method(), $metodos, true) && $request->routeIs($patron)) {
                return $this->throttle->handle($request, $next, $limitador);
            }
        }

        return $next($request);
    }
}
