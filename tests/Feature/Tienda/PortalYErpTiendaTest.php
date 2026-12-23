<?php

use App\Enums\EstadoEnvio;
use App\Enums\EstadoProcesamientoEvento;
use App\Enums\PasarelaPago;
use App\Enums\TipoMetodoEnvio;
use App\Models\ConfiguracionPasarela;
use App\Models\DireccionCliente;
use App\Models\Envio;
use App\Models\EventoPasarela;
use App\Models\MetodoEnvio;
use App\Models\Pedido;
use App\Models\RegistroAuditoria;
use App\Models\User;
use App\Services\Pagos\SimuladorPasarela;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/AyudasCompra.php';

beforeEach(function () {
    pasarelaLista();
});

function pedidoPagado(User $usuario): Pedido
{
    $metodo = recogerEnTienda();
    test()->actingAs($usuario)->post(route('tienda.carrito.lineas.store'), ['variante_id' => varianteEnVenta(15000, '5')->id, 'cantidad' => 1]);
    test()->post(route('tienda.checkout.store'), ['telefono' => '5512345678', 'metodo_envio_id' => $metodo->id, 'acepta_terminos' => true]);
    $pedido = Pedido::query()->latest('id')->firstOrFail();
    test()->post(route('tienda.pagos.store', $pedido->id), ['metodo' => 'tarjeta', 'token_id' => SimuladorPasarela::TOKEN_APROBADA, 'device_session_id' => str_repeat('0', 32)]);

    return $pedido->refresh();
}

test('the portal lists only the customer orders and shows the receipt without cfdi', function () {
    $propio = comprador();
    $pedido = pedidoPagado($propio);
    pedidoPagado(comprador());

    $this->actingAs($propio)->get(route('cuenta.pedidos.index'))->assertInertia(fn (Assert $page) => $page
        ->component('cuenta/pedidos/Index')
        ->has('pedidos.data', 1)
        ->where('pedidos.data.0.folio', $pedido->folio));

    $this->get(route('cuenta.pedidos.show', $pedido->id))->assertInertia(fn (Assert $page) => $page
        ->component('cuenta/pedidos/Show')
        ->where('pedido.estadoPago.valor', 'pagado')
        ->where('pedido.envio.estado.valor', 'pendiente')
        ->missing('pedido.notas_internas'));

    $this->get(route('cuenta.pedidos.comprobante', $pedido->id))->assertInertia(fn (Assert $page) => $page
        ->component('cuenta/pedidos/Comprobante')
        ->has('cobros', 1));

    $this->getJson(route('cuenta.compras.resumen'))->assertOk()->assertJsonPath('ultimoPedido.folio', $pedido->folio);
});

test('addresses are managed only within the own customer', function () {
    $usuario = comprador();
    $datos = ['destinatario' => 'Ana', 'calle' => 'Reforma', 'numero_exterior' => '10', 'colonia' => 'Centro', 'municipio' => 'Cuauhtémoc', 'estado' => 'CDMX', 'codigo_postal' => '06000'];

    $this->actingAs($usuario)->post(route('cuenta.direcciones.store'), $datos)->assertSessionHasNoErrors();
    $propia = DireccionCliente::query()->sole();
    expect($propia->es_predeterminada)->toBeTrue();

    $this->actingAs(comprador())->put(route('cuenta.direcciones.update', $propia->id), [...$datos, 'calle' => 'Otra'])->assertNotFound();
    $this->delete(route('cuenta.direcciones.destroy', $propia->id))->assertNotFound();

    expect($propia->refresh()->calle)->toBe('Reforma');
});

test('erp screens require their tienda permissions', function () {
    $sinPermiso = User::factory()->conRol('compras')->create();
    $ventas = User::factory()->conRol('ventas')->create();

    $this->actingAs($sinPermiso)->get(route('admin.tienda.envios.index'))->assertForbidden();
    $this->get(route('admin.tienda.pasarela.edit'))->assertForbidden();

    $this->actingAs($ventas)->get(route('admin.tienda.envios.index'))->assertOk();
    $this->get(route('admin.tienda.carritos.index'))->assertOk();
    $this->get(route('admin.tienda.pasarela.edit'))->assertForbidden();
    $this->get(route('admin.tienda.eventos.index'))->assertForbidden();
});

test('gateway configuration is saved encrypted, secrets never reach the browser nor the audit log', function () {
    $admin = User::factory()->conRol('administrador')->create();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('admin.tienda.pasarela.update'), [
            'merchant_id' => 'mabc123',
            'llave_publica' => 'pk_publica123',
            'llave_privada' => 'sk_secreta_muy_privada',
            'webhook_usuario' => 'openpay',
            'webhook_password' => 'contrasena-webhook-secreta',
            'metodo_tarjeta' => true,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.tienda.pasarela.edit'));

    $guardada = ConfiguracionPasarela::vigente();
    expect($guardada->llavePrivada())->toBe('sk_secreta_muy_privada')
        ->and(DB::table('configuraciones_pasarela')->value('llave_privada'))->not->toContain('sk_secreta');

    $this->get(route('admin.tienda.pasarela.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('configuracion.tiene_llave_privada', true)
        ->missing('configuracion.llave_privada'));
    expect(json_encode($this->get(route('admin.tienda.pasarela.edit'))->viewData('page')['props']))->not->toContain('sk_secreta');

    $auditoria = RegistroAuditoria::query()->where('accion', 'configurar_pasarela')->sole();
    expect(json_encode($auditoria->toArray()))->not->toContain('sk_secreta')->not->toContain('contrasena-webhook');

    // Un campo secreto vacío conserva el guardado.
    $this->put(route('admin.tienda.pasarela.update'), ['merchant_id' => 'mabc123', 'llave_publica' => 'pk_publica123', 'llave_privada' => ''])->assertSessionHasNoErrors();
    expect(ConfiguracionPasarela::vigente()->llavePrivada())->toBe('sk_secreta_muy_privada');
});

test('editing the gateway requires the sensitive permission and password confirmation', function () {
    $finanzas = User::factory()->conRol('finanzas')->create();

    $this->actingAs($finanzas)->get(route('admin.tienda.pasarela.edit'))->assertOk();
    $this->withSession(['auth.password_confirmed_at' => time()])->put(route('admin.tienda.pasarela.update'), ['merchant_id' => 'x'])->assertForbidden();

    $admin = User::factory()->conRol('administrador')->create();
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => null])->put(route('admin.tienda.pasarela.update'), ['merchant_id' => 'x'])
        ->assertRedirect(route('password.confirm'));
});

test('shipping methods with zones and rates are configured from the erp and quoted by postal code', function () {
    $admin = User::factory()->conRol('administrador')->create();

    $this->actingAs($admin)->post(route('admin.tienda.metodos-envio.store'), [
        'nombre' => 'Paquetería estándar',
        'clave' => 'estandar',
        'tipo' => TipoMetodoEnvio::Paqueteria->value,
        'envio_gratis_desde_centavos' => 100000,
        'activo' => true,
        'orden' => 1,
        'zonas' => [[
            'nombre' => 'CDMX',
            'cobertura_nacional' => false,
            'rangos_codigo_postal' => [['desde' => '01000', 'hasta' => '16999']],
            'prioridad' => 0,
            'activo' => true,
            'tarifas' => [['costo_centavos' => 9900, 'dias_entrega_minimo' => 2, 'dias_entrega_maximo' => 4, 'activo' => true]],
        ]],
    ])->assertSessionHasNoErrors();

    $metodo = MetodoEnvio::query()->where('clave', 'estandar')->sole();
    expect($metodo->zonas()->sole()->tarifas()->sole()->costo_centavos)->toBe(9900);

    $cliente = comprador();
    $this->actingAs($cliente)->post(route('tienda.carrito.lineas.store'), ['variante_id' => varianteEnVenta(15000, '5')->id, 'cantidad' => 1]);

    $this->get(route('tienda.checkout.show', ['codigo_postal' => '06000']))->assertInertia(fn (Assert $page) => $page
        ->where('envio.opciones.0.costoCentavos', 9900)
        ->where('envio.opciones.0.diasEntregaMaximo', 4));
    $this->get(route('tienda.checkout.show', ['codigo_postal' => '64000']))->assertInertia(fn (Assert $page) => $page->has('envio.opciones', 0));

    // El checkout a domicilio suma el envío como línea del pedido.
    $this->post(route('tienda.checkout.store'), [
        'telefono' => '5512345678',
        'metodo_envio_id' => $metodo->id,
        'direccion' => ['destinatario' => 'Ana', 'calle' => 'Reforma', 'numero_exterior' => '10', 'colonia' => 'Centro', 'municipio' => 'Cuauhtémoc', 'estado' => 'CDMX', 'codigo_postal' => '06000'],
        'guardar_direccion' => true,
        'acepta_terminos' => true,
    ])->assertSessionHasNoErrors();

    $pedido = Pedido::query()->sole();
    expect($pedido->total_centavos)->toBe(15000 + 9900)
        ->and($pedido->direccion_entrega['codigo_postal'])->toBe('06000')
        ->and($pedido->envio->costo_centavos)->toBe(9900)
        ->and(DireccionCliente::query()->count())->toBe(1);
});

test('shipping status and tracking are updated in the erp and shown to the customer', function () {
    $usuario = comprador();
    $pedido = pedidoPagado($usuario);
    $envio = Envio::query()->where('pedido_id', $pedido->id)->sole();
    $ventas = User::factory()->conRol('ventas')->create();

    $this->actingAs($ventas)->patch(route('admin.tienda.envios.update', $envio->id), ['estado' => EstadoEnvio::Enviado->value])
        ->assertSessionHasErrors();
    $this->patch(route('admin.tienda.envios.update', $envio->id), ['estado' => EstadoEnvio::ListoParaRecoger->value])->assertSessionHasNoErrors();

    $this->actingAs($usuario)->get(route('cuenta.pedidos.show', $pedido->id))->assertInertia(fn (Assert $page) => $page
        ->where('pedido.envio.estado.valor', 'listo_para_recoger'));
});

test('a failed gateway event can be retried only with the sensitive permission', function () {
    $evento = EventoPasarela::query()->forceCreate([
        'pasarela' => PasarelaPago::Simulador,
        'clave_idempotencia' => hash('sha256', 'x'),
        'tipo' => 'charge.succeeded',
        'id_cargo_pasarela' => 'simdesconocido',
        'carga_util' => ['type' => 'charge.succeeded', 'transaction' => ['id' => 'simdesconocido']],
        'estado_procesamiento' => EstadoProcesamientoEvento::Error,
        'error' => 'prueba',
    ]);

    $this->actingAs(User::factory()->conRol('finanzas')->create())->post(route('admin.tienda.eventos.reintentar', $evento->id))->assertForbidden();

    $admin = User::factory()->conRol('administrador')->create();
    $this->actingAs($admin)->get(route('admin.tienda.eventos.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->missing('eventos.data.0.carga_util'));
    $this->post(route('admin.tienda.eventos.reintentar', $evento->id))->assertRedirect();

    expect($evento->refresh()->estado_procesamiento)->toBe(EstadoProcesamientoEvento::Ignorado);
});
