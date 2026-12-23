<?php

namespace App\Support;

use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Support\Facades\Context;
use Inertia\ExceptionResponse;
use Inertia\Inertia;

/**
 * Páginas de error con la marca (Inertia v3, `Inertia::handleExceptionsUsing`).
 *
 * Responde con el componente `errores/Estado` a 403, 404, 419, 429, 500 y 503 en visitas de Inertia y en solicitudes
 * que no esperan JSON (las llamadas JSON conservan la respuesta JSON de Laravel). Con `APP_DEBUG` activo, los 500 conservan la página de depuración de Laravel.
 *
 * 500 y 503 se renderizan SIN datos compartidos: pueden deberse a la base de datos o al mantenimiento, y
 * resolver `auth`/`empresa` volvería a fallar. El frontend tolera la ausencia de esas props.
 */
class PaginasError
{
    /** @var list<int> */
    public const ESTADOS = [403, 404, 419, 429, 500, 503];

    /** @var list<int> */
    private const SIN_DATOS_COMPARTIDOS = [500, 503];

    public static function responder(ExceptionResponse $respuesta): ?ExceptionResponse
    {
        $estado = $respuesta->statusCode();

        $esVisitaInertia = $respuesta->request->hasHeader('X-Inertia');

        if (! in_array($estado, self::ESTADOS, true) || ($respuesta->request->expectsJson() && ! $esVisitaInertia)) {
            return null;
        }

        if ($estado === 500 && config('app.debug')) {
            return null;
        }

        $referencia = Context::get(RegistradorAuditoria::CLAVE_CORRELACION);

        $respuesta->render('errores/Estado', [
            'estado' => $estado,
            'referencia' => $estado === 500 && is_string($referencia) ? $referencia : null,
        ]);

        if (in_array($estado, self::SIN_DATOS_COMPARTIDOS, true)) {
            // Descarta también lo que el middleware ya compartió (closures que tocarían la base de datos).
            Inertia::flushShared();

            return $respuesta;
        }

        return $respuesta->withSharedData();
    }
}
