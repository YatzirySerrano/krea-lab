<?php

use App\Actions\Tienda\CrearPedidoTienda;
use App\Actions\Tienda\GestionarCarrito;
use App\Enums\EstadoUsoPromocion;
use App\Models\Caja;
use App\Models\Carrito;
use App\Models\CuentaFinanciera;
use App\Models\Cupon;
use App\Models\Pedido;
use App\Models\SesionCaja;
use App\Models\User;
use App\Models\UsoCupon;
use App\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\PuntoVenta\MundoMostrador;
use Tests\TestCase;

require_once __DIR__.'/../Feature/Tienda/AyudasCompra.php';

uses(TestCase::class, DatabaseMigrations::class);

/*
| Dos compradores hacen checkout al mismo tiempo con un cupón de un solo uso: el bloqueo de cupón y promoción en
| `CargadorPromociones` (y el conteo de usos con lectura bloqueante) deja que solo uno obtenga el descuento. Solo con
| MySQL: DB_CONNECTION=mysql DB_DATABASE=<base aislada> DB_URL= php artisan test --group=mysql
*/

test('two buyers checking out at the same time with a single use coupon only get one discount', function () {
    pasarelaLista();
    $metodo = recogerEnTienda();
    $cupon = Cupon::factory()->create(['codigo' => 'UNICO', 'limite_usos' => 1]);
    $cupon->promocion->update(['tipo_descuento' => 'monto_fijo', 'porcentaje' => null, 'monto_centavos' => 5000]);

    $compradores = collect([1, 2])->map(function (): array {
        $usuario = comprador();
        $carritos = app(GestionarCarrito::class);
        /** @var Carrito $carrito */
        $carrito = $carritos->carritoDeUsuario($usuario, crear: true);
        $carritos->agregar($carrito, varianteEnVenta(20000, '5'), 1);
        $carritos->aplicarCupon($carrito, 'UNICO');

        return ['usuario' => $usuario, 'carrito' => $carrito];
    });

    $hijos = [];
    DB::disconnect();

    foreach ($compradores as $comprador) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            DB::purge();

            try {
                app(CrearPedidoTienda::class)->ejecutar(
                    Carrito::query()->findOrFail($comprador['carrito']->id),
                    User::query()->findOrFail($comprador['usuario']->id),
                    ['telefono' => '5512345678', 'metodo_envio_id' => $metodo->id],
                );
            } catch (ValidationException) {
                // El que pierde ve el cupón agotado.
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

    expect(UsoCupon::query()->whereIn('estado', EstadoUsoPromocion::cuentanParaLimite())->count())->toBe(1)
        ->and(Pedido::query()->where('total_centavos', 15000)->count())->toBe(1)
        ->and(Pedido::query()->count())->toBe(1);
})->group('mysql')->skip(fn () => DB::getDriverName() !== 'mysql' || ! function_exists('pcntl_fork'), 'Requiere MySQL y pcntl');

test('two registers redeeming a single use coupon at the same time redeem it once', function () {
    $mundo = MundoMostrador::crear();
    $sesion = $mundo->abrir();
    $cupon = Cupon::factory()->create(['codigo' => 'MOSTRADOR1', 'limite_usos' => 1]);
    $cupon->promocion->update(['tipo_descuento' => 'monto_fijo', 'porcentaje' => null, 'monto_centavos' => 5000]);

    $segundaCaja = Caja::factory()->create(['almacen_id' => $mundo->finanzas->almacen->id, 'cuenta_efectivo_id' => CuentaFinanciera::factory()->caja()->create(['nombre' => 'Caja 2'])->id]);
    $segundoCajero = User::factory()->conRol('ventas')->create();
    $segundaSesion = $mundo->abrir(usuario: $segundoCajero, caja: $segundaCaja);

    $hijos = [];
    DB::disconnect();

    foreach ([[$sesion->id, $mundo->cajero->id], [$segundaSesion->id, $segundoCajero->id]] as [$sesionId, $cajeroId]) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            DB::purge();

            try {
                // El efectivo recibido cubre el total con o sin descuento.
                $mundo->vender(SesionCaja::query()->findOrFail($sesionId), MundoMostrador::efectivo(116000), cupones: ['MOSTRADOR1'], usuario: User::query()->findOrFail($cajeroId));
            } catch (ValidationException) {
                // La caja que pierde ve el cupón agotado.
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

    expect(UsoCupon::query()->count())->toBe(1)
        ->and(Venta::query()->count())->toBe(1);
})->group('mysql')->skip(fn () => DB::getDriverName() !== 'mysql' || ! function_exists('pcntl_fork'), 'Requiere MySQL y pcntl');
