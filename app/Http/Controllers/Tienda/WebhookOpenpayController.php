<?php

namespace App\Http\Controllers\Tienda;

use App\Actions\Tienda\RegistrarEventoPasarela;
use App\Enums\PasarelaPago;
use App\Http\Controllers\Controller;
use App\Models\ConfiguracionPasarela;
use App\Services\Auditoria\RegistradorAuditoria;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Context;

/**
 * `POST /webhooks/openpay` (docs/OPENPAY.md §9.3). Fuera de las áreas autenticadas, sin CSRF y con límite de
 * solicitudes (`throttle:webhooks-openpay`).
 *
 * 1. HTTP Basic comparado con `hash_equals` contra la configuración; si falla → 401 y registro del intento en la
 *    auditoría (solo IP y tipo, nunca el cuerpo ni las credenciales recibidas).
 * 2. `verification`: guarda el código para capturarlo en el panel de Openpay y responde 200.
 * 3. Otros tipos: se guarda el evento (idempotente) y se procesa en cola; siempre 200, también duplicados y tipos
 *    desconocidos.
 */
class WebhookOpenpayController extends Controller
{
    public function __invoke(Request $request, RegistrarEventoPasarela $eventos, RegistradorAuditoria $auditoria): Response
    {
        Context::add('origen_auditoria', 'webhook');
        $configuracion = ConfiguracionPasarela::vigente();
        $usuario = $configuracion->usuarioWebhook();
        $password = $configuracion->passwordWebhook();

        $valido = $usuario !== null && $password !== null
            && hash_equals($usuario, (string) $request->getUser())
            && hash_equals($password, (string) $request->getPassword());

        if (! $valido) {
            $auditoria->registrar('webhook_rechazado', 'tienda', descripcion: 'Webhook de Openpay con autenticación inválida', contexto: ['ip' => $request->ip()]);

            return response('', 401, ['WWW-Authenticate' => 'Basic realm="webhooks"']);
        }

        /** @var array<string, mixed> $carga */
        $carga = $request->json()->all();
        $tipo = is_scalar($carga['type'] ?? null) ? (string) $carga['type'] : null;

        if ($tipo === 'verification') {
            $codigo = is_scalar($carga['verification_code'] ?? null) ? mb_substr((string) $carga['verification_code'], 0, 40) : null;

            if ($configuracion->exists && $codigo !== null) {
                $configuracion->forceFill(['codigo_verificacion_webhook' => $codigo, 'verificacion_recibida_en' => CarbonImmutable::now()])->save();
                $auditoria->registrar('webhook_verificacion', 'tienda', $configuracion, descripcion: 'Código de verificación del webhook recibido');
            }

            return response('', 200);
        }

        $eventos->ejecutar(PasarelaPago::Openpay, $carga);

        return response('', 200);
    }
}
