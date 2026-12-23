<?php

use App\Enums\EstadoPedido;
use App\Enums\EstadoUsoPromocion;
use App\Models\Cupon;
use App\Models\Pedido;
use App\Models\UsoCupon;

require_once __DIR__.'/../Feature/Tienda/AyudasCompra.php';

pest()->group('browser');

/*
| Recorrido completo en el navegador con el simulador de pagos: ficha → carrito → checkout → pago con tarjeta
| de prueba → resultado confirmado consultando el cargo.
*/

test('a customer buys from the product page through the simulated card payment', function () {
    pasarelaLista();
    recogerEnTienda();
    $variante = varianteEnVenta(18000, '4');
    $this->actingAs(comprador());

    $pagina = visit(route('tienda.productos.show', $variante->producto->slug))
        ->assertSee('Agregar al carrito')
        ->press('Agregar al carrito')
        ->assertSee('Ver carrito')
        ->assertNoSmoke();

    $pagina->navigate(route('tienda.carrito.index'))
        ->assertSee($variante->producto->nombre)
        ->click('Continuar con la compra')
        ->assertSee('Tu pedido')
        ->fill('telefono', '5512345678')
        ->check('#acepta-terminos')
        ->press('Continuar al pago')
        ->assertSee('Modo simulado')
        ->assertSee('Tarjeta de prueba (simulada)')
        ->click('button[type="submit"]')
        ->assertSee('¡Gracias! Tu pago está confirmado')
        ->assertNoSmoke();

    expect(Pedido::query()->sole()->estado)->toBe(EstadoPedido::Confirmado);
});

test('a customer applies a coupon in the cart and pays the discounted total', function () {
    pasarelaLista();
    recogerEnTienda();
    $cupon = Cupon::factory()->create(['codigo' => 'BIENVENIDA']);
    $cupon->promocion->update(['nombre' => 'Primera compra', 'tipo_descuento' => 'monto_fijo', 'porcentaje' => null, 'monto_centavos' => 3000]);
    $variante = varianteEnVenta(18000, '4');
    $this->actingAs(comprador());

    visit(route('tienda.productos.show', $variante->producto->slug))
        ->press('Agregar al carrito')
        ->assertSee('Ver carrito')
        ->navigate(route('tienda.carrito.index'))
        ->fill('#codigo-cupon', 'bienvenida')
        ->press('Aplicar')
        ->assertSee('Primera compra')
        ->assertSee('$150.00')
        ->click('Continuar con la compra')
        ->assertSee('Primera compra')
        ->fill('telefono', '5512345678')
        ->check('#acepta-terminos')
        ->press('Continuar al pago')
        ->assertSee('Modo simulado')
        ->click('button[type="submit"]')
        ->assertSee('¡Gracias! Tu pago está confirmado')
        ->assertNoSmoke();

    expect(Pedido::query()->sole()->total_centavos)->toBe(15000)
        ->and(UsoCupon::query()->sole()->estado)->toBe(EstadoUsoPromocion::Aplicado);
});
