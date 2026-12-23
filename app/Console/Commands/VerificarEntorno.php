<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Providers\SeguridadServiceProvider;
use App\Support\Permisos\CatalogoPermisos;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Throwable;

/**
 * Revisa la configuración crítica de un servidor de producción (docs/DEPLOYMENT.md §19). Nunca imprime secretos:
 * solo informa si existen y si son válidos. Sale con código 1 si alguna comprobación falla.
 */
#[Signature('krea:verificar-entorno')]
#[Description('Verifica la configuración crítica de producción (depuración, llave, HTTPS, cola, programador, pasarela, discos)')]
class VerificarEntorno extends Command
{
    private const string OK = 'ok';

    private const string AVISO = 'aviso';

    private const string FALLA = 'falla';

    /** Minutos máximos sin latido del programador o con un trabajo esperando en la cola. */
    private const int MINUTOS_TOLERANCIA = 10;

    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $resultados = [];

    public function handle(): int
    {
        $this->revisarAplicacion();
        $this->revisarSesion();
        $this->revisarBaseDeDatos();
        $this->revisarCola();
        $this->revisarProgramador();
        $this->revisarPasarela();
        $this->revisarDiscos();
        $this->revisarCorreoYRegistros();
        $this->revisarSeguridad();

        $etiquetas = [self::OK => '<fg=green>OK</>', self::AVISO => '<fg=yellow>AVISO</>', self::FALLA => '<fg=red>FALLA</>'];

        $this->table(
            ['Estado', 'Comprobación', 'Detalle'],
            array_map(fn (array $fila): array => [$etiquetas[$fila[0]], $fila[1], $fila[2]], $this->resultados),
        );

        $fallas = count(array_filter($this->resultados, fn (array $fila): bool => $fila[0] === self::FALLA));
        $avisos = count(array_filter($this->resultados, fn (array $fila): bool => $fila[0] === self::AVISO));

        if ($fallas > 0) {
            $this->components->error("{$fallas} comprobación(es) fallaron y {$avisos} con aviso. No se debe operar en producción así.");

            return self::FAILURE;
        }

        $this->components->info("Entorno listo para producción ({$avisos} aviso(s)).");

        return self::SUCCESS;
    }

    private function revisarAplicacion(): void
    {
        $this->resultado(config('app.env') === 'production', 'APP_ENV', 'Debe ser production; actual: '.config('app.env'));
        $this->resultado(config('app.debug') === false, 'APP_DEBUG', config('app.debug') ? 'Activo: expone trazas y configuración' : 'Desactivado');
        $this->resultado($this->llaveValida(), 'APP_KEY', $this->llaveValida() ? 'Definida y válida para el cifrado configurado' : 'Falta o no corresponde al cifrado (php artisan key:generate)');
        $this->resultado(Str::startsWith((string) config('app.url'), 'https://'), 'APP_URL con HTTPS', (string) config('app.url'));
        $this->resultado(app()->configurationIsCached(), 'Configuración en caché', app()->configurationIsCached() ? 'config:cache aplicado' : 'Ejecuta php artisan optimize', self::AVISO);
    }

    private function revisarSesion(): void
    {
        $this->resultado(config('session.secure') === true, 'Cookie de sesión segura', 'SESSION_SECURE_COOKIE debe ser true');
        $this->resultado(config('session.http_only') === true, 'Cookie de sesión HttpOnly', 'SESSION_HTTP_ONLY debe ser true');
        $this->resultado(in_array(config('session.same_site'), ['lax', 'strict'], true), 'SameSite de la sesión', 'Actual: '.var_export(config('session.same_site'), true));
        $this->resultado(config('session.encrypt') === true, 'Sesión cifrada', 'SESSION_ENCRYPT=true recomendado', self::AVISO);
    }

    private function revisarBaseDeDatos(): void
    {
        try {
            DB::connection()->getPdo();
            $this->resultado(true, 'Conexión a la base de datos', 'Disponible');
        } catch (Throwable) {
            $this->resultado(false, 'Conexión a la base de datos', 'No se pudo conectar (revisa DB_*)');

            return;
        }

        $motor = DB::connection()->getDriverName();
        $this->resultado($motor === 'mysql', 'Motor de base de datos', "Debe ser mysql (motor oficial); actual: {$motor}");

        try {
            $superadministradores = User::role(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->where('activo', true)
                ->whereNotNull('two_factor_confirmed_at')->count();
        } catch (Throwable) {
            $this->resultado(false, 'Esquema y roles', 'No se pudieron leer usuarios y roles: ejecuta migrate --force y krea:sincronizar-permisos');

            return;
        }

        $this->resultado($superadministradores > 0, 'Superadministrador con 2FA', $superadministradores > 0 ? "{$superadministradores} activo(s)" : 'Crea uno con php artisan krea:crear-superadministrador y confirma su 2FA');

        $faltantes = array_diff(array_keys(CatalogoPermisos::permisos()), Permission::query()->pluck('name')->all());
        $this->resultado($faltantes === [], 'Permisos sincronizados', $faltantes === [] ? 'Catálogo completo' : count($faltantes).' faltante(s): php artisan krea:sincronizar-permisos');
    }

    private function revisarCola(): void
    {
        $conexion = (string) config('queue.default');
        $this->resultado($conexion !== 'sync', 'Conexión de la cola', $conexion === 'sync' ? 'sync ejecuta los trabajos dentro de la solicitud' : $conexion);

        if (config("queue.connections.{$conexion}.driver") !== 'database' || ! $this->tablaDisponible('jobs')) {
            return;
        }

        $tabla = (string) config("queue.connections.{$conexion}.table", 'jobs');
        $masAntiguo = DB::table($tabla)->whereNull('reserved_at')->min('available_at');
        $retraso = $masAntiguo === null ? 0 : (int) floor((now()->getTimestamp() - (int) $masAntiguo) / 60);
        $this->resultado($retraso <= self::MINUTOS_TOLERANCIA, 'Trabajador de la cola', $masAntiguo === null ? 'Sin trabajos pendientes' : "El trabajo más antiguo espera {$retraso} min (¿Supervisor activo?)");

        if ($this->tablaDisponible('failed_jobs')) {
            $fallidos = DB::table('failed_jobs')->count();
            $this->resultado($fallidos === 0, 'Trabajos fallidos', $fallidos === 0 ? 'Ninguno' : "{$fallidos} en failed_jobs (php artisan queue:failed)", self::AVISO);
        }
    }

    private function revisarProgramador(): void
    {
        try {
            $latido = Cache::get(SeguridadServiceProvider::CLAVE_LATIDO_PROGRAMADOR);
        } catch (Throwable) {
            $latido = null;
        }

        $vigente = is_string($latido) && CarbonImmutable::parse($latido)->greaterThan(now()->subMinutes(self::MINUTOS_TOLERANCIA));

        $this->resultado($vigente, 'Programador (cron)', $vigente ? "Último latido: {$latido}" : 'Sin latido reciente: agrega el cron de schedule:run (docs/DEPLOYMENT.md §10)');
    }

    private function revisarPasarela(): void
    {
        $pasarela = (string) config('pagos.pasarela');
        $this->resultado($pasarela !== 'simulador', 'Pasarela de pagos', $pasarela === 'simulador' ? 'El simulador local no se permite fuera de local/testing' : $pasarela);
    }

    private function revisarDiscos(): void
    {
        $privado = rtrim((string) config('filesystems.disks.local.root'), '/');
        $publico = rtrim(public_path(), '/');
        $fueraDePublic = $privado !== '' && ! Str::startsWith($privado, $publico);

        $this->resultado($fueraDePublic, 'Disco privado fuera de public/', $privado);
        $this->resultado(config('filesystems.default') !== 'public', 'Disco predeterminado no público', 'FILESYSTEM_DISK='.config('filesystems.default'));
        $this->resultado(is_dir($privado) && is_writable($privado), 'Disco privado escribible', is_dir($privado) ? 'Permisos de escritura' : 'No existe');

        $enlace = public_path('storage');
        $enlaceCorrecto = ! file_exists($enlace) || (is_link($enlace) && realpath($enlace) === realpath(storage_path('app/public')));
        $this->resultado($enlaceCorrecto, 'Enlace public/storage', $enlaceCorrecto ? 'Solo expone storage/app/public' : 'public/storage no apunta a storage/app/public');
    }

    private function revisarCorreoYRegistros(): void
    {
        $correo = (string) config('mail.default');
        $this->resultado(! in_array($correo, ['log', 'array'], true), 'Correo saliente', "MAIL_MAILER={$correo}");

        $nivel = (string) config('logging.channels.'.config('logging.default').'.level', config('logging.level', 'debug'));
        $this->resultado($nivel !== 'debug', 'Nivel de registros', "Nivel: {$nivel} (debug puede registrar datos sensibles)", self::AVISO);
    }

    private function revisarSeguridad(): void
    {
        $this->resultado(config('krea.seguridad.exigir_2fa_erp') === true, '2FA obligatoria en el ERP', 'KREA_EXIGIR_2FA_ERP debe ser true (en producción se exige de todos modos)', self::AVISO);
        $this->resultado(config('seguridad.csp.habilitada') === true, 'Content-Security-Policy', 'CSP_HABILITADA debe ser true');
        $this->resultado(config('seguridad.csp.solo_reporte') !== true, 'CSP aplicada', 'CSP_SOLO_REPORTE=true solo reporta; actívala tras validar en staging', self::AVISO);
    }

    private function llaveValida(): bool
    {
        $llave = (string) config('app.key');

        if (Str::startsWith($llave, 'base64:')) {
            $llave = (string) base64_decode(Str::after($llave, 'base64:'), true);
        }

        return $llave !== '' && Encrypter::supported($llave, (string) config('app.cipher'));
    }

    private function tablaDisponible(string $tabla): bool
    {
        try {
            return Schema::hasTable($tabla);
        } catch (Throwable) {
            return false;
        }
    }

    private function resultado(bool $cumple, string $comprobacion, string $detalle, string $severidad = self::FALLA): void
    {
        $this->resultados[] = [$cumple ? self::OK : $severidad, $comprobacion, $detalle];
    }
}
