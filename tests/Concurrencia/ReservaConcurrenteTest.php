<?php

use App\Actions\Comercial\GestionarPedidos;
use App\Enums\CanalPedido;
use App\Enums\ConceptoLinea;
use App\Enums\EstadoReservaInventario;
use App\Enums\TipoMovimientoInventario;
use App\Models\Almacen;
use App\Models\Cliente;
use App\Models\Existencia;
use App\Models\Material;
use App\Models\Pedido;
use App\Models\ReservaInventario;
use App\Models\User;
use App\Services\Inventario\ServicioInventario;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, DatabaseMigrations::class);

/*
| Dos compradores compiten por la última pieza (tienda en línea). El bloqueo `lockForUpdate` sobre
| `existencias.cantidad_reservada` impide reservarla dos veces. Solo con MySQL:
| DB_CONNECTION=mysql DB_DATABASE=<base aislada> DB_URL= php artisan test --group=mysql
*/

test('two buyers racing for the last unit never both reserve it', function () {
    $almacen = Almacen::factory()->create(['es_predeterminado' => true]);
    $material = Material::factory()->create();
    $articulo = $material->articulo;
    app(ServicioInventario::class)->registrar($articulo, $almacen, TipoMovimientoInventario::InventarioInicial, '1', '10');

    $vendedor = User::factory()->create();
    $pedidos = collect([1, 2])->map(fn (): Pedido => app(GestionarPedidos::class)->crear(Cliente::factory()->create(), CanalPedido::TiendaEnLinea, [
        ['concepto' => ConceptoLinea::Servicio, 'descripcion' => 'Pieza', 'cantidad' => '1', 'precio_lista_centavos' => 1000, 'precio_incluye_impuestos' => true, 'impuesto' => null],
    ], 0, $vendedor));

    $hijos = [];
    DB::disconnect();

    foreach ($pedidos as $pedido) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            DB::purge();

            for ($intento = 0; $intento < 5; $intento++) {
                try {
                    app(ServicioInventario::class)->reservar(Pedido::query()->findOrFail($pedido->id), $articulo, '1', now()->addMinutes(30));
                    break;
                } catch (ValidationException) {
                    // Sin disponible: el otro comprador ganó la pieza.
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

    expect(ReservaInventario::query()->where('estado', EstadoReservaInventario::Activa)->count())->toBe(1)
        ->and(Existencia::query()->where('articulo_inventario_id', $articulo->id)->sole()->cantidad_reservada)->toBe('1.0000');
})->group('mysql')->skip(fn () => DB::getDriverName() !== 'mysql' || ! function_exists('pcntl_fork'), 'Requiere MySQL y pcntl');
