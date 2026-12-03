<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe el ERP a usuarios activos con el permiso `erp.acceder` y 2FA confirmada.
 */
class AccesoErp
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        abort_unless($usuario instanceof User && $usuario->tieneAccesoErp(), 403);

        if (config('krea.seguridad.exigir_2fa_erp') && ! $usuario->tieneDosFactoresConfirmado()) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'Activa la autenticación de dos factores para acceder al ERP.',
            ]);

            return redirect()->route('security.edit');
        }

        return $next($request);
    }
}
