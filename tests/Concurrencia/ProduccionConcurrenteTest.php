<?php

require_once __DIR__.'/../Feature/Produccion/Ayudantes.php';

use App\Actions\Produccion\CrearOrdenProduccion;
use App\Actions\Produccion\GestionarOrdenesProduccion;
use App\Enums\EstadoOrdenProduccion;
use App\Enums\TipoMovimientoInventario;
use App\Models\Existencia;
use App\Models\MovimientoInventario;
use App\Models\OrdenProduccion;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, DatabaseMigrations::class);

/*
| Concurrencia real: dos procesos (pcntl_fork) liberan a la vez dos OP que necesitan el último material; la reserva
| bajo bloqueo deja liberar solo una, y esa inicia consumiendo su reserva.
| Solo con MySQL: DB_CONNECTION=mysql DB_DATABASE=krea_lab_pruebas DB_URL= php artisan test --group=mysql
*/

test('two orders released at once for the last material: exactly one is released and starts, stock never goes negative', function () {
    $mundo = mundoProduccion('1260', '10');
    $crear = app(CrearOrdenProduccion::class);
    $ordenes = app(GestionarOrdenesProduccion::class);
    $ids = [];

    foreach ([1, 2] as $_) {
        $orden = $crear->paraStock($mundo['variante'], '10', $mundo['almacen'], $mundo['usuario']);
        $ordenes->planificar($orden, $mundo['usuario']);
        $ids[] = $orden->id;
    }

    $usuarioId = $mundo['usuario']->id;
    $hijos = [];
    DB::disconnect();

    foreach ($ids as $id) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            DB::purge();

            try {
                app(GestionarOrdenesProduccion::class)->liberar(OrdenProduccion::query()->findOrFail($id), User::query()->findOrFail($usuarioId));
            } catch (ValidationException) {
                // El material ya está apartado por la otra orden: resultado esperado.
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

    $estados = OrdenProduccion::query()->whereIn('id', $ids)->pluck('estado')->map(fn (EstadoOrdenProduccion $e): string => $e->value)->sort()->values()->all();
    $filamento = Existencia::query()->where('articulo_inventario_id', $mundo['filamento']->id)->sole();

    expect($estados)->toBe(['en_cola', 'planificada'])
        ->and($filamento->cantidad_reservada)->toBe('1260.0000');

    $liberada = OrdenProduccion::query()->whereIn('id', $ids)->where('estado', EstadoOrdenProduccion::EnCola)->sole();
    $ordenes->iniciar($liberada, $mundo['usuario']);

    expect(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::ConsumoProduccion)->count())->toBe(2)
        ->and($filamento->fresh()->cantidad)->toBe('0.0000')
        ->and($filamento->fresh()->cantidad_reservada)->toBe('0.0000')
        ->and(Existencia::query()->where('articulo_inventario_id', $mundo['caja']->id)->sole()->cantidad)->toBe('0.0000');
})->group('mysql')->skip(fn () => DB::getDriverName() !== 'mysql' || ! function_exists('pcntl_fork'), 'Requiere MySQL y pcntl');
