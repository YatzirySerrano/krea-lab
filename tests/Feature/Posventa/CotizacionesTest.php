<?php

use App\Actions\Comercial\GestionarCotizaciones;
use App\Enums\CanalPedido;
use App\Enums\EstadoCotizacion;
use App\Models\Cotizacion;
use App\Models\Pedido;
use App\Models\PoliticaPosventa;
use App\Models\Rol;
use App\Models\User;
use App\Notifications\CotizacionEnviada;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Feature\Finanzas\MundoFinanciero;

if (! function_exists('personalCotizacionesCon')) {
    /**
     * @param  list<string>  $permisos
     */
    function personalCotizacionesCon(array $permisos): User
    {
        $nombre = 'prueba_'.Str::lower(Str::random(8));
        Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
            ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

        return User::factory()->conRol($nombre)->create();
    }
}

beforeEach(function () {
    Notification::fake();
    $this->mundo = MundoFinanciero::crear();
    PoliticaPosventa::query()->create(['dias_vigencia_cotizacion' => 15]);
    $this->mundo->cliente->forceFill(['correo' => 'cliente@example.test'])->save();
    $this->vendedor = personalCotizacionesCon([
        'comercial.cotizaciones.consultar', 'comercial.cotizaciones.crear', 'comercial.cotizaciones.enviar', 'comercial.cotizaciones.convertir',
        'comercial.pedidos.consultar',
    ]);
});

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function datosCotizacion(object $prueba, array $extra = []): array
{
    return [
        'cliente_id' => $prueba->mundo->cliente->id,
        'titulo' => 'Letrero para recepción',
        'lineas' => [
            ['variante_producto_id' => $prueba->mundo->variante->id, 'cantidad' => '2'],
            ['concepto' => 'servicio', 'descripcion' => 'Diseño a medida', 'precio' => '500.00', 'precio_incluye_impuestos' => true, 'impuesto_id' => $prueba->mundo->iva->id, 'cantidad' => '1'],
        ],
        ...$extra,
    ];
}

function cotizacionEnviada(object $prueba): Cotizacion
{
    $prueba->actingAs($prueba->vendedor)->post(route('admin.comercial.cotizaciones.store'), datosCotizacion($prueba))->assertSessionHasNoErrors();
    $cotizacion = Cotizacion::query()->latest('id')->firstOrFail();
    $prueba->actingAs($prueba->vendedor)->post(route('admin.comercial.cotizaciones.enviar', $cotizacion))->assertSessionHasNoErrors();

    return $cotizacion->fresh();
}

test('sending emails a signed link and a sent quote cannot be edited, only versioned', function () {
    $cotizacion = cotizacionEnviada($this);

    expect($cotizacion->estado)->toBe(EstadoCotizacion::Enviada)
        ->and($cotizacion->total_centavos)->toBe(282000);
    Notification::assertSentOnDemand(CotizacionEnviada::class);

    $this->actingAs($this->vendedor)->put(route('admin.comercial.cotizaciones.update', $cotizacion), datosCotizacion($this, ['titulo' => 'Cambio']))->assertForbidden();

    $this->actingAs($this->vendedor)->post(route('admin.comercial.cotizaciones.versionar', $cotizacion))->assertRedirect();
    $nueva = Cotizacion::query()->latest('id')->firstOrFail();
    expect($nueva->version)->toBe(2)
        ->and($nueva->folio)->toBe($cotizacion->folio)
        ->and($nueva->estado)->toBe(EstadoCotizacion::Borrador)
        ->and($nueva->lineas()->count())->toBe(2);

    $this->actingAs($this->vendedor)->post(route('admin.comercial.cotizaciones.enviar', $nueva))->assertSessionHasNoErrors();
    expect($cotizacion->fresh()->estado)->toBe(EstadoCotizacion::Reemplazada);
});

test('the customer accepts through the signed link without logging in and the ip is recorded', function () {
    $cotizacion = cotizacionEnviada($this);
    $enlace = URL::temporarySignedRoute('cuenta.cotizaciones.consulta', $cotizacion->finVigencia(), ['cotizacion' => $cotizacion->uuid]);

    $this->get($enlace)->assertOk()->assertInertia(fn ($pagina) => $pagina
        ->component('tienda/cotizaciones/Consulta')
        ->missing('cotizacion.costo_estandar_centavos')
        ->missing('cotizacion.notas_internas'));

    $aceptar = URL::temporarySignedRoute('cuenta.cotizaciones.consulta.aceptar', $cotizacion->finVigencia(), ['cotizacion' => $cotizacion->uuid]);
    $this->post($aceptar, [], ['REMOTE_ADDR' => '203.0.113.7'])->assertRedirect();

    $cotizacion->refresh();
    expect($cotizacion->estado)->toBe(EstadoCotizacion::Aceptada)
        ->and($cotizacion->respuesta_ip)->toBe('203.0.113.7')
        ->and($cotizacion->respondida_en)->not->toBeNull();
});

test('tampered or expired links are rejected', function () {
    $cotizacion = cotizacionEnviada($this);
    $enlace = URL::temporarySignedRoute('cuenta.cotizaciones.consulta.aceptar', $cotizacion->finVigencia(), ['cotizacion' => $cotizacion->uuid]);

    $this->post(preg_replace('/signature=[0-9a-f]{4}/', 'signature=0000', $enlace))->assertForbidden();
    $this->post(str_replace($cotizacion->uuid, (string) Str::uuid(), $enlace))->assertNotFound();
    $this->post(route('cuenta.cotizaciones.consulta.aceptar', ['cotizacion' => $cotizacion->uuid]))->assertForbidden();

    $this->travelTo($cotizacion->finVigencia()->addMinute());
    $this->post($enlace)->assertForbidden();

    expect($cotizacion->fresh()->estado)->toBe(EstadoCotizacion::Enviada);
});

test('an accepted quote converts to a single confirmed order', function () {
    $cotizacion = cotizacionEnviada($this);
    app(GestionarCotizaciones::class)->responder($cotizacion, true, null, '127.0.0.1', 'prueba');

    $this->actingAs($this->vendedor)->post(route('admin.comercial.cotizaciones.convertir', $cotizacion))->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($this->vendedor)->post(route('admin.comercial.cotizaciones.convertir', $cotizacion))->assertForbidden();

    $pedido = Pedido::query()->sole();
    expect($pedido->canal)->toBe(CanalPedido::Cotizacion)
        ->and($pedido->total_centavos)->toBe(282000)
        ->and($cotizacion->fresh()->estado)->toBe(EstadoCotizacion::Convertida)
        ->and($cotizacion->fresh()->pedido_id)->toBe($pedido->id);
});

test('standard cost and margin are hidden without their permissions', function () {
    $this->mundo->variante->forceFill(['costo_estimado_centavos' => 40000])->save();
    $cotizacion = cotizacionEnviada($this);

    $this->actingAs($this->vendedor)->get(route('admin.comercial.cotizaciones.show', $cotizacion))
        ->assertInertia(fn ($pagina) => $pagina->where('verCostos', false)->where('verMargen', false)
            ->missing('cotizacion.costo_estandar_centavos')->missing('cotizacion.margen'));

    $this->actingAs($this->mundo->usuario)->get(route('admin.comercial.cotizaciones.show', $cotizacion))
        ->assertInertia(fn ($pagina) => $pagina->where('verCostos', true)
            ->where('cotizacion.lineas.0.costo_centavos', 80000)
            ->where('cotizacion.costo_estandar_centavos', null));
});

test('discounts require their own permission', function () {
    $this->actingAs($this->vendedor)
        ->post(route('admin.comercial.cotizaciones.store'), datosCotizacion($this, ['descuento_global' => '100.00']))
        ->assertSessionHasErrors('descuento_global');

    expect(Cotizacion::query()->count())->toBe(0);
});

test('a customer only sees their own sent quotes in the portal', function () {
    $cotizacion = cotizacionEnviada($this);
    $propio = User::factory()->conRol(CatalogoPermisos::ROL_CLIENTE)->create();
    $this->mundo->cliente->forceFill(['usuario_id' => $propio->id])->save();
    $intruso = User::factory()->conRol(CatalogoPermisos::ROL_CLIENTE)->create();

    $this->actingAs($intruso)->get(route('cuenta.cotizaciones.show', $cotizacion))->assertForbidden();
    $this->actingAs($intruso)->post(route('cuenta.cotizaciones.aceptar', $cotizacion))->assertForbidden();

    $this->actingAs($propio)->post(route('cuenta.cotizaciones.rechazar', $cotizacion), ['motivo' => 'Fuera de presupuesto'])->assertRedirect();
    expect($cotizacion->fresh()->estado)->toBe(EstadoCotizacion::Rechazada);
});
