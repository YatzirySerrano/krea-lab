<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marca como no indexables las áreas privadas (ERP, portal, ajustes y autenticación) con `X-Robots-Tag`,
 * además del bloqueo en robots.txt, que por sí solo no impide indexar URLs enlazadas.
 */
class ImpedirIndexacionPrivada
{
    /**
     * @var list<string>
     */
    private const array RUTAS_PRIVADAS = [
        'admin', 'admin/*', 'cuenta', 'cuenta/*', 'settings', 'settings/*', 'dashboard',
        'login', 'register', 'forgot-password', 'reset-password', 'reset-password/*', 'two-factor-challenge',
        'email/*', 'user/*', 'confirm-password',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);

        if ($request->is(...self::RUTAS_PRIVADAS)) {
            $respuesta->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $respuesta;
    }
}
