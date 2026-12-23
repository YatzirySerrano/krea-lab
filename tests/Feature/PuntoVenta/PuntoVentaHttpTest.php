<?php

use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Models\Promocion;
use App\Models\Rol;
use App\Models\SesionCaja;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaSesionCaja;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\PuntoVenta\MundoMostrador;

/**
 * @param  list<string>  $permisos
 */
function personalMostradorCon(array $permisos): User
{
    $nombre = 'prueba_'.Str::lower(Str::random(8));
    Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
        ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

    return User::factory()->conRol($nombre)->create();
}

beforeEach(function () {
    $this->mundo = MundoMostrador::crear();
    $this->f = $this->mundo->finanzas;
});

/**
 * @return array<string, mixed>
 */
function ventaHttp(int $varianteId, string $recibido = '1160.00', array $extra = []): array
{
    return [
        'lineas' => [['variante_producto_id' => $varianteId, 'cantidad' => '1']],
        'pagos' => [['metodo' => 'efectivo', 'recibido' => $recibido]],
        'clave_idempotencia' => (string) Str::uuid(),
        ...$extra,
    ];
}

test('a cashier opens a session, scans by SKU, sells and gets a printable ticket without costs', function () {
    $this->actingAs($this->mundo->cajero)
        ->post(route('admin.punto-venta.sesiones.store'), ['caja_id' => $this->mundo->caja->id, 'fondo' => '0', 'clave_idempotencia' => (string) Str::uuid()])
        ->assertRedirect(route('admin.punto-venta.mostrador'));
    $sesion = SesionCaja::query()->sole();

    $this->get(route('admin.punto-venta.mostrador'))
        ->assertInertia(fn (Assert $p) => $p->component('admin/punto-venta/Mostrador')->where('sesion.id', $sesion->id)->where('puedeDescontar', false));

    $busqueda = $this->getJson(route('admin.punto-venta.sesiones.variantes', ['sesion' => $sesion, 'buscar' => $this->f->variante->sku]))
        ->assertOk()
        ->assertJsonPath('resultados.0.id', $this->f->variante->id)
        ->assertJsonPath('resultados.0.exacta', true)
        ->json('resultados.0');
    expect(array_keys($busqueda))->toEqualCanonicalizing(['id', 'nombre', 'detalle', 'sku', 'codigo_barras', 'exacta', 'precio_centavos', 'existencia']);

    $this->postJson(route('admin.punto-venta.sesiones.cotizar', $sesion), ['lineas' => [['variante_producto_id' => $this->f->variante->id, 'cantidad' => '2']]])
        ->assertOk()
        ->assertJsonPath('total_centavos', 232000);

    $respuesta = $this->post(route('admin.punto-venta.sesiones.ventas.store', $sesion), ventaHttp($this->f->variante->id, '1200'));
    $ticket = VentaSesionCaja::query()->sole();
    $respuesta->assertRedirect(route('admin.punto-venta.tickets.show', $ticket));

    $pagina = $this->get(route('admin.punto-venta.tickets.show', $ticket))
        ->assertInertia(fn (Assert $p) => $p
            ->component('admin/punto-venta/Ticket')
            ->where('leyenda', 'Este documento no es un comprobante fiscal digital (CFDI).')
            ->where('ticket.total_centavos', 116000)
            ->where('pagos.0.cambio_centavos', 4000)
            ->where('puedeCancelar', false)
            ->etc());

    expect(json_encode($pagina->viewData('page')['props']))->not->toContain('costo');
});

test('sessions, tickets and searches are isolated between cashiers', function () {
    $sesion = $this->mundo->abrir();
    $ticket = $this->mundo->vender($sesion, MundoMostrador::efectivo(116000));
    $otro = User::factory()->conRol('ventas')->create();

    $this->actingAs($otro)->post(route('admin.punto-venta.sesiones.ventas.store', $sesion), ventaHttp($this->f->variante->id))->assertForbidden();
    $this->getJson(route('admin.punto-venta.sesiones.variantes', ['sesion' => $sesion, 'buscar' => 'P']))->assertForbidden();
    $this->postJson(route('admin.punto-venta.sesiones.cotizar', $sesion), ['lineas' => [['variante_producto_id' => $this->f->variante->id, 'cantidad' => '1']]])->assertForbidden();
    $this->get(route('admin.punto-venta.sesiones.show', $sesion))->assertForbidden();
    $this->get(route('admin.punto-venta.tickets.show', $ticket))->assertForbidden();
    $this->post(route('admin.punto-venta.sesiones.cerrar', $sesion), ['contado' => '0', 'clave_idempotencia' => (string) Str::uuid()])->assertForbidden();
    $this->post(route('admin.punto-venta.sesiones.movimientos.store', $sesion), ['tipo' => 'entrada', 'monto' => '10', 'cuenta_contraparte_id' => $this->f->banco->id, 'motivo' => 'x', 'clave_idempotencia' => (string) Str::uuid()])->assertForbidden();

    expect(Venta::query()->count())->toBe(1)->and($sesion->fresh()->estado)->toBe(EstadoSesionCaja::Abierta);
});

test('a supervisor can close another cashier session and consult it, but not sell in it', function () {
    $sesion = $this->mundo->abrir();
    $supervisor = personalMostradorCon(['punto_venta.sesiones.supervisar', 'punto_venta.cortes.consultar', 'punto_venta.vender']);

    $this->actingAs($supervisor)->post(route('admin.punto-venta.sesiones.ventas.store', $sesion), ventaHttp($this->f->variante->id))->assertForbidden();
    $this->get(route('admin.punto-venta.sesiones.show', $sesion))->assertOk();
    $this->post(route('admin.punto-venta.sesiones.cerrar', $sesion), ['contado' => '0', 'clave_idempotencia' => (string) Str::uuid()])->assertRedirect();

    expect($sesion->fresh()->estado)->toBe(EstadoSesionCaja::Cerrada)->and($sesion->fresh()->cerrada_por)->toBe($supervisor->id);
});

test('administrative screens and sensitive actions require their permissions', function (string $metodo, string $ruta, array $parametros) {
    $this->actingAs($this->mundo->cajero)->{$metodo}(route($ruta, $parametros))->assertForbidden();
})->with([
    'cajas' => ['post', 'admin.punto-venta.cajas.store', []],
    'promociones' => ['get', 'admin.punto-venta.promociones.index', []],
    'crear promoción' => ['post', 'admin.punto-venta.promociones.store', []],
    'reporte' => ['get', 'admin.punto-venta.reporte', []],
]);

test('cancelling a ticket needs the sensitive permission and a reason', function () {
    $sesion = $this->mundo->abrir();
    $ticket = $this->mundo->vender($sesion, MundoMostrador::efectivo(116000));

    $this->actingAs($this->mundo->cajero)->post(route('admin.punto-venta.tickets.cancelar', $ticket), ['motivo' => 'Error'])->assertForbidden();

    $this->mundo->cajero->givePermissionTo('punto_venta.ventas.cancelar');
    $this->post(route('admin.punto-venta.tickets.cancelar', $ticket), ['motivo' => ''])->assertSessionHasErrors('motivo');
    $this->post(route('admin.punto-venta.tickets.cancelar', $ticket), ['motivo' => 'Cliente se arrepintió'])->assertRedirect();

    expect($ticket->fresh()->nota_credito_id)->not->toBeNull();
});

test('a card number cannot be captured as the terminal reference', function () {
    $sesion = $this->mundo->abrir();

    $this->actingAs($this->mundo->cajero)
        ->post(route('admin.punto-venta.sesiones.ventas.store', $sesion), ventaHttp($this->f->variante->id, extra: [
            'pagos' => [['metodo' => MetodoPago::Tarjeta->value, 'monto' => '1160', 'referencia' => '4111 1111 1111 1111']],
        ]))
        ->assertSessionHasErrors('pagos.0.referencia');

    $this->post(route('admin.punto-venta.sesiones.ventas.store', $sesion), ventaHttp($this->f->variante->id, extra: [
        'pagos' => [['metodo' => MetodoPago::Tarjeta->value, 'monto' => '1160', 'referencia' => '4111111111111111']],
    ]))->assertSessionHasErrors('pagos.0.referencia');

    expect(Venta::query()->count())->toBe(0);
});

test('a promotion validity captured in commercial time is stored in UTC', function () {
    $gestor = personalMostradorCon(['punto_venta.promociones.gestionar']);

    $this->actingAs($gestor)->post(route('admin.punto-venta.promociones.store'), [
        'nombre' => 'Fin de semana', 'tipo_descuento' => 'porcentaje', 'porcentaje' => '15', 'alcance' => 'pedido',
        'inicia_en' => '2026-12-19T00:00', 'termina_en' => '2026-12-21T00:00', 'acumulable' => false,
        'canal_tienda_en_linea' => false, 'canal_punto_venta' => true, 'requiere_cupon' => false, 'activa' => true,
    ])->assertRedirect();

    $promocion = Promocion::query()->sole();
    expect($promocion->inicia_en->utc()->format('Y-m-d H:i'))->toBe('2026-12-19 06:00')
        ->and($promocion->termina_en->utc()->format('Y-m-d H:i'))->toBe('2026-12-21 06:00');

    $this->get(route('admin.punto-venta.promociones.edit', $promocion))
        ->assertInertia(fn (Assert $p) => $p->where('promocion.inicia_en', '2026-12-19T00:00')->etc());
});
