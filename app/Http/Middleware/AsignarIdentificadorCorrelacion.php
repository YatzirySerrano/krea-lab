<?php

namespace App\Http\Middleware;

use App\Services\Auditoria\RegistradorAuditoria;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Asigna un identificador de correlación por solicitud. Context lo propaga a jobs en cola.
 */
class AsignarIdentificadorCorrelacion
{
    public function handle(Request $request, Closure $next): Response
    {
        $recibido = $request->headers->get('X-Correlation-Id');
        $id = is_string($recibido) && Str::isUuid($recibido) ? $recibido : (string) Str::uuid();

        Context::add(RegistradorAuditoria::CLAVE_CORRELACION, $id);

        $response = $next($request);
        $response->headers->set('X-Correlation-Id', $id);

        return $response;
    }
}
