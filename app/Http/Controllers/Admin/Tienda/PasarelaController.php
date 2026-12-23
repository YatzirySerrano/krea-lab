<?php

namespace App\Http\Controllers\Admin\Tienda;

use App\Actions\Tienda\GuardarConfiguracionPasarela;
use App\Enums\TipoCuentaFinanciera;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Tienda\GuardarPasarelaRequest;
use App\Models\ConfiguracionPasarela;
use App\Models\CuentaFinanciera;
use App\Models\User;
use App\Providers\PagosServiceProvider;
use App\Support\Formato;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Configuración de Openpay (solo sandbox). Las llaves secretas nunca se envían al navegador: solo se indica si
 * están capturadas. Editar exige `tienda.pasarela.configurar` (sensible), 2FA (middleware `erp`) y confirmar la
 * contraseña (`password.confirm`).
 */
class PasarelaController extends Controller
{
    public function edit(Request $request): Response
    {
        Gate::authorize('tienda.pasarela.consultar');
        $configuracion = ConfiguracionPasarela::vigente();

        return Inertia::render('admin/tienda/pasarela/Edit', [
            'configuracion' => [
                'merchant_id' => $configuracion->merchant_id,
                'llave_publica' => $configuracion->llave_publica,
                'tiene_llave_privada' => $configuracion->llave_privada !== null && $configuracion->llave_privada !== '',
                'webhook_usuario' => $configuracion->webhook_usuario,
                'tiene_webhook_password' => $configuracion->webhook_password !== null && $configuracion->webhook_password !== '',
                'cuenta_financiera_id' => $configuracion->cuenta_financiera_id,
                'metodo_tarjeta' => $configuracion->metodo_tarjeta,
                'metodo_tienda' => $configuracion->metodo_tienda,
                'metodo_spei' => $configuracion->metodo_spei,
                'usar_3ds' => $configuracion->usar_3ds,
                'minutos_reserva' => $configuracion->minutos_reserva,
                'horas_vigencia_referencia' => $configuracion->horas_vigencia_referencia,
                'codigo_verificacion_webhook' => $configuracion->codigo_verificacion_webhook,
                'verificacion_recibida_en' => Formato::fechaHora($configuracion->verificacion_recibida_en),
                'actualizado_en' => Formato::fechaHora($configuracion->updated_at),
            ],
            'estado' => [
                'pasarelaActiva' => PagosServiceProvider::usaSimulador() ? 'simulador' : 'openpay',
                'modo' => 'sandbox',
                'credencialesCompletas' => $configuracion->tieneCredencialesOpenpay(),
                'webhookUrl' => route('tienda.webhooks.openpay'),
                'minutosReservaPredeterminados' => (int) config('pagos.reservas.minutos_tarjeta'),
                'horasReferenciaPredeterminadas' => (int) config('pagos.reservas.horas_referencia'),
            ],
            'cuentas' => CuentaFinanciera::query()->where('activa', true)->where('tipo', TipoCuentaFinanciera::Pasarela->value)->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (CuentaFinanciera $cuenta): array => ['valor' => (string) $cuenta->id, 'etiqueta' => $cuenta->nombre])->all(),
            'puedeConfigurar' => $request->user()?->can('tienda.pasarela.configurar') ?? false,
        ]);
    }

    public function update(GuardarPasarelaRequest $request, GuardarConfiguracionPasarela $guardar): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $guardar->ejecutar($request->datos(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Configuración de la pasarela guardada.']);

        return to_route('admin.tienda.pasarela.edit');
    }
}
