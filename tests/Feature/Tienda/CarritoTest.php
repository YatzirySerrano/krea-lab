<?php

use App\Enums\EstadoCarrito;
use App\Enums\TipoProducto;
use App\Models\Carrito;
use App\Models\ComponentePaquete;
use App\Models\LineaCarrito;
use App\Models\OpcionPersonalizacion;
use App\Models\Producto;
use App\Models\VarianteProducto;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/AyudasCompra.php';

test('a guest adds a product and the server computes the price ignoring any sent by the browser', function () {
    $variante = varianteEnVenta(25000, '5');

    $this->post(route('tienda.carrito.lineas.store'), [
        'variante_id' => $variante->id,
        'cantidad' => 2,
        'precio_centavos' => 1,
    ])->assertRedirect()->assertCookie(config('pagos.carrito.cookie'));

    $carrito = Carrito::query()->sole();
    expect($carrito->usuario_id)->toBeNull()
        ->and($carrito->lineas()->sole()->cantidad)->toBe(2);

    $this->withCookie(config('pagos.carrito.cookie'), $carrito->uuid)
        ->get(route('tienda.carrito.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tienda/carrito/Index')
            ->where('carrito.totalCentavos', 50000)
            ->where('carrito.lineas.0.precioUnitarioCentavos', 25000)
            ->where('carrito.puedeComprar', true));
});

test('products subject to quotation, inactive ones and quantities above stock are rejected', function () {
    $cotizacion = varianteEnVenta(0, '5');
    $this->post(route('tienda.carrito.lineas.store'), ['variante_id' => $cotizacion->id, 'cantidad' => 1])
        ->assertSessionHasErrors(['variante_id' => 'Este producto se vende bajo cotización: solicita una cotización.']);

    $agotada = varianteEnVenta(10000, '2');
    $this->post(route('tienda.carrito.lineas.store'), ['variante_id' => $agotada->id, 'cantidad' => 3])
        ->assertSessionHasErrors('cantidad');

    $this->post(route('tienda.carrito.lineas.store'), ['variante_id' => $agotada->id, 'cantidad' => 100])
        ->assertSessionHasErrors('cantidad');

    expect(LineaCarrito::query()->count())->toBe(0);
});

test('personalization is validated by the catalog validator and separates lines', function () {
    $variante = varianteEnVenta(20000, '10');
    $opcion = OpcionPersonalizacion::query()->create(['producto_id' => $variante->producto_id, 'etiqueta' => 'Grabado', 'tipo' => 'texto', 'es_obligatoria' => true, 'max_caracteres' => 10, 'costo_adicional_centavos' => 3000, 'orden' => 0, 'activo' => true]);

    $this->post(route('tienda.carrito.lineas.store'), ['variante_id' => $variante->id, 'cantidad' => 1])
        ->assertSessionHasErrors();

    $usuario = comprador();
    $this->actingAs($usuario);
    $this->post(route('tienda.carrito.lineas.store'), ['variante_id' => $variante->id, 'cantidad' => 1, 'personalizacion' => [$opcion->id => 'ANA']])->assertSessionHasNoErrors();
    $this->post(route('tienda.carrito.lineas.store'), ['variante_id' => $variante->id, 'cantidad' => 1, 'personalizacion' => [$opcion->id => 'LUIS']])->assertSessionHasNoErrors();
    $this->post(route('tienda.carrito.lineas.store'), ['variante_id' => $variante->id, 'cantidad' => 1, 'personalizacion' => [$opcion->id => ' ANA ']])->assertSessionHasNoErrors();

    $lineas = LineaCarrito::query()->orderBy('id')->get();
    expect($lineas)->toHaveCount(2)
        ->and($lineas->first()->cantidad)->toBe(2);

    $carrito = Carrito::query()->where('usuario_id', $usuario->id)->sole();
    $this->get(route('tienda.carrito.index'))
        ->assertInertia(fn (Assert $page) => $page->where('carrito.totalCentavos', 3 * 23000)->has('carrito.lineas.0.personalizacion', 1));
});

test('the guest cart merges into the account cart after login', function () {
    $variante = varianteEnVenta(10000, '10');
    $usuario = comprador();

    $this->post(route('tienda.carrito.lineas.store'), ['variante_id' => $variante->id, 'cantidad' => 2]);
    $invitado = Carrito::query()->sole();

    $this->actingAs($usuario)
        ->withCookie(config('pagos.carrito.cookie'), $invitado->uuid)
        ->get(route('tienda.carrito.index'))
        ->assertInertia(fn (Assert $page) => $page->where('carrito.cantidad', 2)->where('carritoEncabezado.piezas', 2));

    expect($invitado->refresh()->estado)->toBe(EstadoCarrito::Fusionado)
        ->and(Carrito::query()->where('usuario_id', $usuario->id)->sole()->lineas()->sole()->cantidad)->toBe(2);
});

test('a line of another cart cannot be modified', function () {
    $variante = varianteEnVenta(10000, '10');
    $ajeno = Carrito::query()->forceCreate(['uuid' => (string) str()->uuid(), 'usuario_id' => comprador()->id, 'estado' => EstadoCarrito::Activo, 'ultima_actividad_en' => now()]);
    $linea = LineaCarrito::query()->forceCreate(['carrito_id' => $ajeno->id, 'variante_producto_id' => $variante->id, 'cantidad' => 1, 'huella_personalizacion' => str_repeat('0', 64)]);

    $this->actingAs(comprador())->patch(route('tienda.carrito.lineas.update', $linea->id), ['cantidad' => 3])->assertNotFound();
    $this->delete(route('tienda.carrito.lineas.destroy', $linea->id))->assertNotFound();

    expect($linea->refresh()->cantidad)->toBe(1);
});

test('package availability is limited by its scarcest component', function () {
    $componente = varianteEnVenta(5000, '3');
    $otro = varianteEnVenta(5000, '10');
    $paquete = Producto::factory()->publicado()->create(['tipo' => TipoProducto::Paquete]);
    $variantePaquete = VarianteProducto::factory()->create(['producto_id' => $paquete->id, 'precio_centavos' => 12000]);
    ComponentePaquete::query()->forceCreate(['producto_id' => $paquete->id, 'variante_producto_id' => $componente->id, 'cantidad' => '1', 'orden' => 0]);
    ComponentePaquete::query()->forceCreate(['producto_id' => $paquete->id, 'variante_producto_id' => $otro->id, 'cantidad' => '2', 'orden' => 1]);

    $this->actingAs(comprador());
    $this->post(route('tienda.carrito.lineas.store'), ['variante_id' => $variantePaquete->id, 'cantidad' => 4])->assertSessionHasErrors('cantidad');
    $this->post(route('tienda.carrito.lineas.store'), ['variante_id' => $variantePaquete->id, 'cantidad' => 3])->assertSessionHasNoErrors();

    expect(LineaCarrito::query()->sole()->cantidad)->toBe(3);
});
