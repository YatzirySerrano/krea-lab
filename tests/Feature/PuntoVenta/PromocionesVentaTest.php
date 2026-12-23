<?php

use App\Actions\PuntoVenta\CancelarVentaMostrador;
use App\Enums\AlcancePromocion;
use App\Enums\EstadoUsoPromocion;
use App\Enums\TipoObjetivoPromocion;
use App\Models\AplicacionPromocion;
use App\Models\Cliente;
use App\Models\Cupon;
use App\Models\Promocion;
use App\Models\UsoCupon;
use App\Models\Venta;
use Illuminate\Validation\ValidationException;
use Tests\Feature\PuntoVenta\MundoMostrador;

/*
| Promociones y cupones aplicados en el mostrador: el descuento vive en la línea de venta y el uso se registra en la
| misma transacción. Importes ilustrativos (P = 116 000 con IVA incluido).
*/

beforeEach(function () {
    $this->mundo = MundoMostrador::crear();
    $this->f = $this->mundo->finanzas;
    $this->sesion = $this->mundo->abrir();
});

test('an automatic product promotion discounts the line and records its origin', function () {
    $promocion = Promocion::factory()->create(['alcance' => AlcancePromocion::Productos, 'porcentaje' => '10']);
    $promocion->reglas()->create(['tipo_objetivo' => TipoObjetivoPromocion::Producto, 'objetivo_id' => $this->f->variante->producto_id]);

    $ticket = $this->f->paso(
        ['VN' => 90000, 'Cob' => 104400, 'Fop' => 104400, 'UB' => 50000, 'Inv' => -40000],
        fn () => $this->mundo->vender($this->sesion, MundoMostrador::efectivo(104400)),
    );
    $linea = $ticket->venta->lineas()->sole();

    expect($ticket->venta->total_centavos)->toBe(104400)
        ->and($linea->descuento_centavos)->toBe(10000)
        ->and($ticket->descuento_promociones_centavos)->toBe(11600)
        ->and(AplicacionPromocion::query()->sole()->only(['promocion_id', 'linea_venta_id', 'descuento_centavos']))
        ->toBe(['promocion_id' => $promocion->id, 'linea_venta_id' => $linea->id, 'descuento_centavos' => 11600]);
});

test('promotions outside the channel or not yet valid do not apply', function () {
    Promocion::factory()->create(['canal_punto_venta' => false]);
    Promocion::factory()->create(['inicia_en' => now()->addHour()]);
    Promocion::factory()->create(['activa' => false]);

    expect($this->mundo->vender($this->sesion, MundoMostrador::efectivo(116000))->venta->total_centavos)->toBe(116000)
        ->and(AplicacionPromocion::query()->count())->toBe(0);
});

test('a coupon applies only when captured and its use is recorded once with the sale', function () {
    $cupon = Cupon::factory()->create(['codigo' => 'MOSTRADOR50']);
    $cupon->promocion->update(['tipo_descuento' => 'monto_fijo', 'porcentaje' => null, 'monto_centavos' => 5000]);

    expect($this->mundo->vender($this->sesion, MundoMostrador::efectivo(116000))->venta->total_centavos)->toBe(116000);

    $ticket = $this->mundo->vender($this->sesion, MundoMostrador::efectivo(111000), cupones: ['mostrador50 ']);

    expect($ticket->venta->total_centavos)->toBe(111000)
        ->and(UsoCupon::query()->sole()->only(['cupon_id', 'venta_id', 'descuento_centavos']))->toBe(['cupon_id' => $cupon->id, 'venta_id' => $ticket->venta_id, 'descuento_centavos' => 5000]);
});

test('an exhausted coupon is rejected and the sale is not recorded', function () {
    $cupon = Cupon::factory()->create(['codigo' => 'UNAVEZ', 'limite_usos' => 1]);
    $this->mundo->vender($this->sesion, MundoMostrador::efectivo(104400), cupones: ['UNAVEZ']);

    expect(fn () => $this->mundo->vender($this->sesion, MundoMostrador::efectivo(116000), cupones: ['UNAVEZ']))
        ->toThrow(ValidationException::class, 'agotaron')
        ->and(Venta::query()->count())->toBe(1)
        ->and(UsoCupon::query()->where('cupon_id', $cupon->id)->count())->toBe(1);
});

test('a per customer limit requires an identified customer and blocks a second use by the same customer', function () {
    Cupon::factory()->create(['codigo' => 'CLIENTE1', 'limite_usos_por_cliente' => 1]);
    $cliente = Cliente::factory()->create();
    $otro = Cliente::factory()->create();

    expect(fn () => $this->mundo->vender($this->sesion, MundoMostrador::efectivo(104400), cupones: ['CLIENTE1']))->toThrow(ValidationException::class, 'identificar al cliente');

    $this->mundo->vender($this->sesion, MundoMostrador::efectivo(104400), cupones: ['CLIENTE1'], cliente: $cliente);

    expect(fn () => $this->mundo->vender($this->sesion, MundoMostrador::efectivo(104400), cupones: ['CLIENTE1'], cliente: $cliente))->toThrow(ValidationException::class, 'límite de usos')
        ->and($this->mundo->vender($this->sesion, MundoMostrador::efectivo(104400), cupones: ['CLIENTE1'], cliente: $otro)->venta->total_centavos)->toBe(104400);
});

test('an unknown or inactive coupon is rejected', function () {
    Cupon::factory()->create(['codigo' => 'APAGADO', 'activo' => false]);

    expect(fn () => $this->mundo->vender($this->sesion, MundoMostrador::efectivo(116000), cupones: ['NOEXISTE']))->toThrow(ValidationException::class, 'NOEXISTE')
        ->and(fn () => $this->mundo->vender($this->sesion, MundoMostrador::efectivo(116000), cupones: ['APAGADO']))->toThrow(ValidationException::class, 'APAGADO');
});

test('cancelling the sale frees the coupon use and the promotion use', function () {
    Cupon::factory()->create(['codigo' => 'LIBERA', 'limite_usos' => 1]);
    $ticket = $this->mundo->vender($this->sesion, MundoMostrador::efectivo(104400), cupones: ['LIBERA']);

    app(CancelarVentaMostrador::class)->ejecutar($ticket, 'Error de captura', $this->f->usuario);

    expect(UsoCupon::query()->sole()->estado)->toBe(EstadoUsoPromocion::Revertido)
        ->and(AplicacionPromocion::query()->sole()->estado)->toBe(EstadoUsoPromocion::Revertido)
        ->and($this->mundo->vender($this->sesion, MundoMostrador::efectivo(104400), cupones: ['LIBERA'])->venta->total_centavos)->toBe(104400);
});

test('a promotion total usage limit is enforced across sales', function () {
    Promocion::factory()->create(['limite_usos_total' => 1, 'porcentaje' => '10']);

    expect($this->mundo->vender($this->sesion, MundoMostrador::efectivo(104400))->venta->total_centavos)->toBe(104400)
        ->and($this->mundo->vender($this->sesion, MundoMostrador::efectivo(116000))->venta->total_centavos)->toBe(116000);
});
