<?php

namespace App\Providers;

use App\Http\Responses\RespuestaNeutraRecuperacionContrasena;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;

/**
 * Límites de abuso y protección contra enumeración de cuentas (docs/SECURITY.md §4).
 *
 * Los limitadores se aplican por nombre de ruta en `App\Http\Middleware\LimitarAbuso`. También registra el latido
 * del programador que revisa `krea:verificar-entorno`.
 */
class SeguridadServiceProvider extends ServiceProvider
{
    public const string CLAVE_LATIDO_PROGRAMADOR = 'krea:latido_programador';

    public function register(): void
    {
        $this->app->singleton(FailedPasswordResetLinkRequestResponse::class, RespuestaNeutraRecuperacionContrasena::class);
        $this->app->singleton(SuccessfulPasswordResetLinkRequestResponse::class, RespuestaNeutraRecuperacionContrasena::class);
    }

    public function boot(): void
    {
        RateLimiter::for('registro', fn (Request $request): array => [
            Limit::perMinute((int) config('seguridad.limites.registro'))->by('registro|'.$request->ip()),
            Limit::perHour(30)->by('registro-hora|'.$request->ip()),
        ]);

        RateLimiter::for('recuperacion-contrasena', fn (Request $request): array => [
            Limit::perMinute((int) config('seguridad.limites.recuperacion_contrasena'))->by('recuperacion|'.$request->ip()),
            // Por correo: impide inundar el buzón de una persona desde muchas IP.
            Limit::perHour(10)->by('recuperacion-correo|'.Str::lower((string) $request->input('email'))),
        ]);

        RateLimiter::for('busqueda-publica', fn (Request $request): Limit => Limit::perMinute((int) config('seguridad.limites.busqueda_publica'))
            ->by('busqueda|'.$request->ip()));

        RateLimiter::for('carrito', fn (Request $request): Limit => Limit::perMinute(60)
            ->by('carrito|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('exportaciones', fn (Request $request): Limit => Limit::perMinute((int) config('seguridad.limites.exportaciones'))
            ->by('exportar|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => Cache::forever(self::CLAVE_LATIDO_PROGRAMADOR, now()->toIso8601String()))
                ->everyMinute()
                ->name('latido-programador')
                ->onOneServer();
        });
    }
}
