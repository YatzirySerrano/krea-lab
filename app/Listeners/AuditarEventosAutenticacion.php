<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Registra en auditoría los eventos de autenticación y seguridad de cuenta.
 * Nunca registra contraseñas ni códigos; solo el identificador del intento.
 */
class AuditarEventosAutenticacion
{
    public function __construct(private readonly RegistradorAuditoria $auditoria) {}

    public function alIniciarSesion(Login $evento): void
    {
        if (! $evento->user instanceof User) {
            return;
        }

        $evento->user->forceFill(['ultimo_acceso_en' => now()])->saveQuietly();
        $this->auditoria->registrar('iniciar_sesion', 'autenticacion', $evento->user, descripcion: 'Inicio de sesión', usuario: $evento->user);
    }

    public function alCerrarSesion(Logout $evento): void
    {
        if ($evento->user instanceof User) {
            $this->auditoria->registrar('cerrar_sesion', 'autenticacion', $evento->user, descripcion: 'Cierre de sesión', usuario: $evento->user);
        }
    }

    public function alFallarInicio(Failed $evento): void
    {
        $correo = is_string($evento->credentials['email'] ?? null) ? $evento->credentials['email'] : null;

        $this->auditoria->registrar(
            accion: 'inicio_fallido',
            modulo: 'autenticacion',
            entidad: $evento->user instanceof User ? $evento->user : null,
            descripcion: 'Intento de inicio de sesión fallido',
            contexto: ['correo' => $correo],
        );
    }

    public function alBloquear(Lockout $evento): void
    {
        $this->auditoria->registrar(
            accion: 'bloqueo_por_intentos',
            modulo: 'autenticacion',
            descripcion: 'Demasiados intentos de inicio de sesión',
            contexto: ['correo' => $evento->request->input('email')],
        );
    }

    public function alRegistrar(Registered $evento): void
    {
        if ($evento->user instanceof User) {
            $this->auditoria->registrar('registro', 'autenticacion', $evento->user, descripcion: 'Registro público de cliente', usuario: $evento->user);
        }
    }

    public function alRestablecerContrasena(PasswordReset $evento): void
    {
        if ($evento->user instanceof User) {
            $this->auditoria->registrar('restablecer_contrasena', 'autenticacion', $evento->user, descripcion: 'Contraseña restablecida', usuario: $evento->user);
        }
    }

    public function alCambiarDosFactores(TwoFactorAuthenticationEnabled|TwoFactorAuthenticationConfirmed|TwoFactorAuthenticationDisabled|RecoveryCodesGenerated|TwoFactorAuthenticationFailed $evento): void
    {
        $accion = match ($evento::class) {
            TwoFactorAuthenticationEnabled::class => '2fa_habilitada',
            TwoFactorAuthenticationConfirmed::class => '2fa_confirmada',
            TwoFactorAuthenticationDisabled::class => '2fa_deshabilitada',
            RecoveryCodesGenerated::class => '2fa_codigos_regenerados',
            default => '2fa_codigo_invalido',
        };

        $this->auditoria->registrar($accion, 'autenticacion', $evento->user, descripcion: 'Cambio de seguridad de la cuenta', usuario: $evento->user);
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $eventos): array
    {
        return [
            Login::class => 'alIniciarSesion',
            Logout::class => 'alCerrarSesion',
            Failed::class => 'alFallarInicio',
            Lockout::class => 'alBloquear',
            Registered::class => 'alRegistrar',
            PasswordReset::class => 'alRestablecerContrasena',
            TwoFactorAuthenticationEnabled::class => 'alCambiarDosFactores',
            TwoFactorAuthenticationConfirmed::class => 'alCambiarDosFactores',
            TwoFactorAuthenticationDisabled::class => 'alCambiarDosFactores',
            RecoveryCodesGenerated::class => 'alCambiarDosFactores',
            TwoFactorAuthenticationFailed::class => 'alCambiarDosFactores',
        ];
    }
}
