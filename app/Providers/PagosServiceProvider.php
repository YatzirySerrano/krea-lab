<?php

namespace App\Providers;

use App\Models\ConfiguracionPasarela;
use App\Services\Pagos\Openpay\OpenpayPasarela;
use App\Services\Pagos\PasarelaPagos;
use App\Services\Pagos\SimuladorPasarela;
use App\Support\Formato;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use LogicException;

/**
 * Tienda en línea y pagos (docs/OPENPAY.md §9).
 *
 * - Enlaza `PasarelaPagos`: Openpay (sandbox) o el simulador. El simulador solo en local/testing: en cualquier otro
 *   ambiente la aplicación no arranca si `pagos.pasarela = simulador`.
 * - Límite de solicitudes del webhook (`webhooks-openpay`).
 * - Tareas programadas: liberación de reservas vencidas (cada minuto) y conciliación de intentos pendientes.
 */
class PagosServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PasarelaPagos::class, function ($app): PasarelaPagos {
            if (self::usaSimulador()) {
                return new SimuladorPasarela;
            }

            /** @var Request $request */
            $request = $app->make('request');

            return new OpenpayPasarela(ConfiguracionPasarela::vigente(), $request->ip() ?? '127.0.0.1');
        });
    }

    public function boot(): void
    {
        $pasarela = config('pagos.pasarela');

        if (! in_array($pasarela, ['openpay', 'simulador'], true)) {
            throw new LogicException('pagos.pasarela debe ser «openpay» o «simulador».');
        }

        if ($pasarela === 'simulador' && ! $this->app->environment(['local', 'testing'])) {
            throw new LogicException('El simulador de pagos solo puede usarse en local o testing. Configura PAGOS_PASARELA=openpay.');
        }

        RateLimiter::for('webhooks-openpay', function (Request $request): Limit {
            $limite = config('pagos.webhook.solicitudes_por_minuto');

            return Limit::perMinute(is_int($limite) ? $limite : 120)->by((string) $request->ip());
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('krea:liberar-reservas')->everyMinute()->withoutOverlapping()->onOneServer();
            $schedule->command('krea:conciliar-pagos')->everyFifteenMinutes()->timezone(Formato::zonaHoraria())->withoutOverlapping()->onOneServer();
        });
    }

    public static function usaSimulador(): bool
    {
        return config('pagos.pasarela') === 'simulador';
    }
}
