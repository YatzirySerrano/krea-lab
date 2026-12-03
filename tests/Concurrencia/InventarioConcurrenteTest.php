<?php

use App\Enums\TipoMovimientoInventario as Tipo;
use App\Models\Almacen;
use App\Models\Existencia;
use App\Models\Material;
use App\Models\MovimientoInventario;
use App\Services\Inventario\ServicioInventario;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, DatabaseMigrations::class);

/*
| Concurrencia real: varios procesos (pcntl_fork) compiten por las mismas existencias en MySQL.
| Solo se ejecuta con MySQL: DB_CONNECTION=mysql DB_DATABASE=krea_lab_pruebas DB_URL= php artisan test --group=mysql
*/

test('concurrent outgoing movements never oversell nor corrupt the running balance', function () {
    $almacen = Almacen::factory()->create();
    $material = Material::factory()->create();
    $articulo = $material->articulo;
    app(ServicioInventario::class)->registrar($articulo, $almacen, Tipo::InventarioInicial, '100', '10');

    $procesos = 4;
    $salidasPorProceso = 30;
    $hijos = [];

    DB::disconnect();

    for ($i = 0; $i < $procesos; $i++) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            DB::purge();

            for ($j = 0; $j < $salidasPorProceso; $j++) {
                try {
                    app(ServicioInventario::class)->registrar($articulo, $almacen, Tipo::Merma, '1', motivo: "proceso {$i}");
                } catch (ValidationException) {
                    // Sin existencias: es el resultado esperado al agotarse.
                }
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

    $mermas = MovimientoInventario::query()->where('tipo', Tipo::Merma)->orderBy('id')->get();

    expect(Existencia::query()->sole()->cantidad)->toBe('0.0000')
        ->and($mermas)->toHaveCount(100)
        ->and($mermas->pluck('saldo_resultante')->map(fn (string $saldo): int => (int) $saldo)->all())
        ->toBe(range(99, 0));
})->group('mysql')->skip(fn () => DB::getDriverName() !== 'mysql' || ! function_exists('pcntl_fork'), 'Requiere MySQL y pcntl');
