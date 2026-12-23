<?php

use App\Models\Producto;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Rules\CodigoBarras;
use Illuminate\Support\Facades\Validator;
use Tests\Feature\PuntoVenta\MundoMostrador;

beforeEach(function () {
    $this->administrador = User::factory()->conRol('administrador')->create();
    $this->producto = Producto::factory()->create(['slug' => 'taza']);
    $this->variante = VarianteProducto::factory()->for($this->producto)->create(['sku' => 'TAZA', 'precio_centavos' => 15000]);
});

test('the barcode rule accepts GTIN codes with a valid check digit', function (string $codigo) {
    expect(Validator::make(['c' => $codigo], ['c' => [new CodigoBarras]])->passes())->toBeTrue();
})->with([
    'EAN-13' => '7501031311309',
    'EAN-13 con verificador 0' => '4006381333931',
    'UPC-A' => '036000291452',
    'EAN-8' => '96385074',
    'GTIN-14' => '10012345678902',
]);

test('the barcode rule rejects wrong check digits, lengths and non digits', function (string $codigo, string $mensaje) {
    $validador = Validator::make(['c' => $codigo], ['c' => [new CodigoBarras]]);

    expect($validador->fails())->toBeTrue()
        ->and($validador->errors()->first('c'))->toContain($mensaje);
})->with([
    'EAN-13 con verificador incorrecto' => ['7501031311308', 'dígito verificador'],
    'UPC-A con verificador incorrecto' => ['036000291453', 'dígito verificador'],
    'longitud no GTIN' => ['1234567890', '8, 12, 13 o 14 dígitos'],
    'con letras' => ['75010313113A9', '8, 12, 13 o 14 dígitos'],
]);

test('a barcode is captured from the ERP, normalized and unique even against deleted variants', function () {
    $this->actingAs($this->administrador)
        ->put(route('admin.catalogo.productos.variantes.update', [$this->producto, $this->variante]), [
            'sku' => 'TAZA',
            'codigo_barras' => ' 7501031 311309 ',
            'activo' => true,
        ])
        ->assertSessionHasNoErrors();

    expect($this->variante->fresh()->codigo_barras)->toBe('7501031311309');

    $this->post(route('admin.catalogo.productos.variantes.store', $this->producto), ['sku' => 'TAZA-2', 'codigo_barras' => '7501031311309'])
        ->assertSessionHasErrors('codigo_barras');

    $borrada = VarianteProducto::factory()->for($this->producto)->create(['sku' => 'TAZA-OLD', 'codigo_barras' => '4006381333931']);
    $borrada->delete();

    $this->post(route('admin.catalogo.productos.variantes.store', $this->producto), ['sku' => 'TAZA-3', 'codigo_barras' => '4006381333931'])
        ->assertSessionHasErrors('codigo_barras');

    $this->post(route('admin.catalogo.productos.variantes.store', $this->producto), ['sku' => 'TAZA-4', 'codigo_barras' => '7501031311308'])
        ->assertSessionHasErrors(['codigo_barras' => 'El dígito verificador del código de barras no es válido.']);

    $this->put(route('admin.catalogo.productos.variantes.update', [$this->producto, $this->variante]), ['sku' => 'TAZA', 'codigo_barras' => '', 'activo' => true])
        ->assertSessionHasNoErrors();

    expect($this->variante->fresh()->codigo_barras)->toBeNull();
});

test('the ERP product list finds a product by the exact barcode of a variant', function () {
    $this->variante->forceFill(['codigo_barras' => '7501031311309'])->save();
    Producto::factory()->create(['nombre' => 'Otra cosa']);

    $this->actingAs($this->administrador)
        ->get(route('admin.catalogo.productos.index', ['buscar' => '7501031311309']))
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina->has('productos.data', 1)->where('productos.data.0.id', $this->producto->id));
});

test('the counter search finds a variant by its scanned barcode as an exact match', function () {
    $mundo = MundoMostrador::crear();
    $variante = $mundo->finanzas->variante;
    $variante->forceFill(['codigo_barras' => '036000291452'])->save();
    $sesion = $mundo->abrir();

    $this->actingAs($mundo->cajero)
        ->getJson(route('admin.punto-venta.sesiones.variantes', ['sesion' => $sesion, 'buscar' => '036000291452']))
        ->assertOk()
        ->assertJsonCount(1, 'resultados')
        ->assertJsonPath('resultados.0.id', $variante->id)
        ->assertJsonPath('resultados.0.exacta', true)
        ->assertJsonPath('resultados.0.codigo_barras', '036000291452');
});
