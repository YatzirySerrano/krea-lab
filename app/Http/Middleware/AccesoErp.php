<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe el ERP a usuarios activos con el permiso `erp.acceder` y 2FA confirmada (siempre en producción).
 */
class AccesoErp
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        abort_unless($usuario instanceof User && $usuario->tieneAccesoErp(), 403);

        // En producción la 2FA es obligatoria aunque la variable de entorno intente desactivarla.
        $exigir2fa = config('krea.seguridad.exigir_2fa_erp') || app()->isProduction();

        if ($exigir2fa && ! $usuario->tieneDosFactoresConfirmado()) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'Activa la autenticación de dos factores para acceder al ERP.',
            ]);

            return redirect()->route('security.edit');
        }

        return $next($request);
    }
}
