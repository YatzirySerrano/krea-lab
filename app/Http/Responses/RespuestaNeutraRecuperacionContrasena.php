<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Misma respuesta exista o no la cuenta (y aunque el envío esté limitado), para no revelar qué correos están
 * registrados (docs/SECURITY.md §4).
 */
class RespuestaNeutraRecuperacionContrasena implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    public const string MENSAJE = 'Si el correo corresponde a una cuenta, te enviaremos un enlace para restablecer tu contraseña.';

    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        return $request->wantsJson()
            ? new JsonResponse(['message' => self::MENSAJE], 200)
            : back()->with('status', self::MENSAJE);
    }
}
