<?php

use App\Models\User;
use App\Providers\SeguridadServiceProvider;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Configuración de un servidor de producción correcto.
 */
function entornoDeProduccionCorrecto(): void
{
    config([
        'app.env' => 'production',
        'app.debug' => false,
        'app.url' => 'https://krea-lab.example.com',
        'session.secure' => true,
        'session.http_only' => true,
        'session.same_site' => 'lax',
        'session.encrypt' => true,
        'queue.default' => 'database',
        'pagos.pasarela' => 'openpay',
        'mail.default' => 'smtp',
        'logging.default' => 'daily',
        'logging.channels.daily.level' => 'warning',
        'krea.seguridad.exigir_2fa_erp' => true,
        'seguridad.csp.habilitada' => true,
        'seguridad.csp.solo_reporte' => false,
    ]);
    User::factory()->conRol(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->create();
    Cache::forever(SeguridadServiceProvider::CLAVE_LATIDO_PROGRAMADOR, now()->toIso8601String());
}

/**
 * @return list<string> filas con estado FALLA
 */
function fallasDeVerificacion(): array
{
    Artisan::call('krea:verificar-entorno');

    return array_values(array_filter(explode("\n", Artisan::output()), fn (string $linea): bool => str_contains($linea, 'FALLA')));
}

test('a correctly configured production environment passes (only the engine is reported when not on MySQL)', function () {
    entornoDeProduccionCorrecto();

    $fallas = fallasDeVerificacion();
    $esperadas = DB::connection()->getDriverName() === 'mysql' ? 0 : 1;

    expect($fallas)->toHaveCount($esperadas);

    if ($esperadas === 1) {
        expect($fallas[0])->toContain('Motor de base de datos');
    } else {
        $this->artisan('krea:verificar-entorno')->assertSuccessful();
    }
});

test('each critical misconfiguration fails the check with a non-zero exit code', function (Closure $estropear, string $comprobacion) {
    entornoDeProduccionCorrecto();
    $estropear();

    expect(collect(fallasDeVerificacion())->contains(fn (string $linea): bool => str_contains($linea, $comprobacion)))->toBeTrue();
    $this->artisan('krea:verificar-entorno')->assertFailed();
})->with([
    'debug enabled' => [fn () => config(['app.debug' => true]), 'APP_DEBUG'],
    'missing app key' => [fn () => config(['app.key' => '']), 'APP_KEY'],
    'plain http url' => [fn () => config(['app.url' => 'http://krea-lab.example.com']), 'APP_URL con HTTPS'],
    'insecure session cookie' => [fn () => config(['session.secure' => false]), 'Cookie de sesión segura'],
    'synchronous queue' => [fn () => config(['queue.default' => 'sync']), 'Conexión de la cola'],
    'stuck queue' => [fn () => DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subHour()->getTimestamp(), 'created_at' => now()->subHour()->getTimestamp()]), 'Trabajador de la cola'],
    'scheduler not running' => [fn () => Cache::forever(SeguridadServiceProvider::CLAVE_LATIDO_PROGRAMADOR, now()->subHour()->toIso8601String()), 'Programador (cron)'],
    'payment simulator' => [fn () => config(['pagos.pasarela' => 'simulador']), 'Pasarela de pagos'],
    'private disk inside public' => [fn () => config(['filesystems.disks.local.root' => public_path('privado')]), 'Disco privado fuera de public/'],
    'mail written to the log' => [fn () => config(['mail.default' => 'log']), 'Correo saliente'],
    'no superadministrator' => [fn () => User::role(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->get()->each->delete(), 'Superadministrador con 2FA'],
    'csp disabled' => [fn () => config(['seguridad.csp.habilitada' => false]), 'Content-Security-Policy'],
]);

test('the check never prints secret values', function () {
    entornoDeProduccionCorrecto();
    config(['pagos.openpay.llave_privada' => 'sk_secreto_de_prueba', 'database.connections.mysql.password' => 'clave-bd-secreta']);

    Artisan::call('krea:verificar-entorno');

    expect(Artisan::output())->not->toContain('sk_secreto_de_prueba')
        ->not->toContain('clave-bd-secreta')
        ->not->toContain((string) config('app.key'));
});
