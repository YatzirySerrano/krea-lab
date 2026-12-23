<?php

use App\Actions\PuntoVenta\GestionarSesionesCaja;
use App\Enums\EstadoSesionCaja;
use App\Enums\TipoMovimientoCaja;
use App\Models\Caja;
use App\Models\CuentaFinanciera;
use App\Models\DocumentoSaldo;
use App\Models\Existencia;
use App\Models\MovimientoCaja;
use App\Models\SesionCaja;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\PuntoVenta\MundoMostrador;
use Tests\TestCase;

uses(TestCase::class, DatabaseMigrations::class);

/*
| Concurrencia real del mostrador: procesos simultáneos con `pcntl_fork`. Solo con MySQL:
| DB_CONNECTION=mysql DB_DATABASE=<base aislada> DB_URL= php artisan test --group=mysql
*/

/**
 * @param  list<Closure(): void>  $tareas
 */
function ejecutarEnParalelo(array $tareas): void
{
    $hijos = [];
    DB::disconnect();

    foreach ($tareas as $tarea) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            DB::purge();

            try {
                $tarea();
            } catch (ValidationException) {
                // Rechazo esperado para el proceso que pierde.
            }

            DB::disconnect();
            posix_kill(getmypid(), SIGKILL);
        }

        $hijos[] = $pid;
    }

    foreach ($hijos as $pid) {
        pcntl_waitpid($pid, $estado);
    }

    DB::reconnect();
}

test('two registers selling the last unit at the same time sell it only once', function () {
    $mundo = MundoMostrador::crear();
    $sesion = $mundo->abrir();
    $mundo->vender($sesion, MundoMostrador::efectivo(116000 * 9), cantidad: '9');

    $segundaCaja = Caja::factory()->create(['almacen_id' => $mundo->finanzas->almacen->id, 'cuenta_efectivo_id' => CuentaFinanciera::factory()->caja()->create(['nombre' => 'Caja 2'])->id]);
    $segundoCajero = User::factory()->conRol('ventas')->create();
    $segundaSesion = $mundo->abrir(usuario: $segundoCajero, caja: $segundaCaja);

    ejecutarEnParalelo([
        fn () => $mundo->vender(SesionCaja::query()->findOrFail($sesion->id), MundoMostrador::efectivo(116000)),
        fn () => $mundo->vender(SesionCaja::query()->findOrFail($segundaSesion->id), MundoMostrador::efectivo(116000), usuario: $segundoCajero),
    ]);

    expect(Venta::query()->count())->toBe(2)
        ->and((float) Existencia::query()->where('articulo_inventario_id', $mundo->finanzas->variante->articulo_inventario_id)->sum('cantidad'))->toBe(0.0)
        ->and(DocumentoSaldo::query()->where('origen_type', 'venta')->count())->toBe(2);
})->group('mysql')->skip(fn () => DB::getDriverName() !== 'mysql' || ! function_exists('pcntl_fork'), 'Requiere MySQL y pcntl');

test('two simultaneous closes of the same session record a single close and a single difference', function () {
    $mundo = MundoMostrador::crear();
    $sesion = $mundo->abrir();
    $mundo->vender($sesion, MundoMostrador::efectivo(116000));
    $supervisor = User::factory()->create();
    $supervisor->givePermissionTo(['erp.acceder', 'punto_venta.sesiones.supervisar']);

    ejecutarEnParalelo([
        fn () => app(GestionarSesionesCaja::class)->cerrar(SesionCaja::query()->findOrFail($sesion->id), $mundo->cajero, 115000, (string) Str::uuid()),
        fn () => app(GestionarSesionesCaja::class)->cerrar(SesionCaja::query()->findOrFail($sesion->id), $supervisor, 114000, (string) Str::uuid()),
    ]);

    $cerrada = $sesion->fresh();
    expect($cerrada->estado)->toBe(EstadoSesionCaja::Cerrada)
        ->and(MovimientoCaja::query()->where('sesion_caja_id', $sesion->id)->where('tipo', TipoMovimientoCaja::Faltante)->count())->toBe(1)
        ->and(MovimientoCaja::query()->where('sesion_caja_id', $sesion->id)->sum('monto_centavos'))->toEqual(abs($cerrada->diferencia_centavos))
        ->and(app(GestionarSesionesCaja::class)->saldoActual($mundo->finanzas->caja))->toBe($cerrada->efectivo_contado_centavos);
})->group('mysql')->skip(fn () => DB::getDriverName() !== 'mysql' || ! function_exists('pcntl_fork'), 'Requiere MySQL y pcntl');
