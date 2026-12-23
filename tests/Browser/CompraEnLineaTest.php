<?php

use App\Enums\EstadoPedido;
use App\Models\Pedido;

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
