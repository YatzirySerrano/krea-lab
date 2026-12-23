<?php

use App\Actions\Posventa\GestionarDevoluciones;
use App\Enums\EstadoDevolucion;
use App\Enums\MetodoPago;
use App\Enums\ResolucionDevolucion;
use App\Enums\TipoMovimientoInventario;
use App\Enums\TipoProducto;
use App\Models\Cliente;
use App\Models\Devolucion;
use App\Models\MovimientoInventario;
use App\Models\NotaCredito;
use App\Models\PoliticaPosventa;
use App\Models\Reembolso;
use App\Models\Rol;
use App\Models\User;
use App\Models\Venta;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Finanzas\MundoFinanciero;

if (! function_exists('personalPosventaCon')) {
    /**
     * @param  list<string>  $permisos
     */
    function personalPosventaCon(array $permisos): User
    {
        $nombre = 'prueba_'.Str::lower(Str::random(8));
        Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
            ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

        return User::factory()->conRol($nombre)->create();
    }
}

beforeEach(function () {
    $this->mundo = MundoFinanciero::crear();
    PoliticaPosventa::query()->create(['dias_ventana_devolucion' => 30]);

    $this->clienteUsuario = User::factory()->conRol(CatalogoPermisos::ROL_CLIENTE)->create();
    $this->mundo->cliente->forceFill(['usuario_id' => $this->clienteUsuario->id])->save();

    $pedido = $this->mundo->pedido('2');
    $this->pago = $this->mundo->cobrar($pedido, 232000, $this->mundo->banco, MetodoPago::Transferencia, 'cobro-1');
    $this->venta = $this->mundo->entregar($pedido);
    $this->linea = $this->venta->lineas()->firstOrFail();
});

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function solicitudDevolucion(Venta $venta, int $lineaId, string $cantidad = '1', array $extra = []): array
{
    return [
        'venta_id' => $venta->id,
        'motivo' => 'defecto',
        'descripcion' => 'La pieza llegó con el grabado incompleto.',
        'lineas' => [['linea_venta_id' => $lineaId, 'cantidad' => $cantidad]],
        'clave_idempotencia' => (string) Str::uuid(),
        ...$extra,
    ];
}

function solicitarDesdePortal(object $prueba, string $cantidad = '1'): Devolucion
{
    $prueba->actingAs($prueba->clienteUsuario)
        ->post(route('cuenta.devoluciones.store'), solicitudDevolucion($prueba->venta, $prueba->linea->id, $cantidad))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    return Devolucion::query()->latest('id')->firstOrFail();
}

test('a full refund flow moves the indicators exactly once and reconciles', function () {
    $devolucion = solicitarDesdePortal($this, '2');
    $erp = $this->mundo->usuario;

    $this->actingAs($erp)->post(route('admin.posventa.devoluciones.aprobar', $devolucion))->assertSessionHasNoErrors();
    $lineaDevolucion = $devolucion->lineas()->firstOrFail();
    $this->actingAs($erp)->post(route('admin.posventa.devoluciones.recibir', $devolucion), [
        'lineas' => [['linea_devolucion_id' => $lineaDevolucion->id, 'cantidad_recibida' => '2', 'condicion' => 'revendible']],
    ])->assertSessionHasNoErrors();

    $this->mundo->paso(
        ['VN' => -200000, 'Cob' => -232000, 'Fop' => -232000, 'UB' => -120000, 'Inv' => 80000],
        fn () => $this->actingAs($erp)->post(route('admin.posventa.devoluciones.resolver', $devolucion), [
            'resolucion' => 'reembolso',
            'pago_id' => $this->pago->id,
        ])->assertSessionHasNoErrors(),
    );

    $devolucion->refresh();
    expect($devolucion->estado)->toBe(EstadoDevolucion::Resuelta)
        ->and($devolucion->resolucion)->toBe(ResolucionDevolucion::Reembolso)
        ->and(NotaCredito::query()->count())->toBe(1)
        ->and(Reembolso::query()->sole()->monto_centavos)->toBe(232000)
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::DevolucionCliente)->count())->toBe(1);

    $this->mundo->paso([], fn () => $this->actingAs($erp)
        ->post(route('admin.posventa.devoluciones.resolver', $devolucion), ['resolucion' => 'reembolso', 'pago_id' => $this->pago->id]));

    $this->mundo->verificarInvariantes();
});

test('a partial return credits only what was received and keeps the rest available', function () {
    $devolucion = solicitarDesdePortal($this, '1');
    $erp = $this->mundo->usuario;
    $this->actingAs($erp)->post(route('admin.posventa.devoluciones.aprobar', $devolucion));
    $this->actingAs($erp)->post(route('admin.posventa.devoluciones.recibir', $devolucion), [
        'lineas' => [['linea_devolucion_id' => $devolucion->lineas()->firstOrFail()->id, 'cantidad_recibida' => '1', 'condicion' => 'merma']],
    ]);

    $this->mundo->paso(
        ['VN' => -100000, 'CxC' => -116000, 'UB' => -60000, 'GO' => 40000],
        fn () => $this->actingAs($erp)->post(route('admin.posventa.devoluciones.resolver', $devolucion), ['resolucion' => 'nota_credito'])->assertSessionHasNoErrors(),
    );

    expect(app(GestionarDevoluciones::class)->cantidadDisponible($this->linea->fresh()))->toBe('1.0000');
    $this->mundo->verificarInvariantes();
});

test('a return cannot exceed what is still available on the sale line', function () {
    solicitarDesdePortal($this, '2');

    $this->actingAs($this->clienteUsuario)
        ->post(route('cuenta.devoluciones.store'), solicitudDevolucion($this->venta, $this->linea->id, '1'))
        ->assertSessionHasErrors('lineas.0.cantidad');
});

test('the portal rejects requests outside the configured window', function () {
    $this->travel(31)->days();

    $this->actingAs($this->clienteUsuario)
        ->post(route('cuenta.devoluciones.store'), solicitudDevolucion($this->venta, $this->linea->id))
        ->assertSessionHasErrors('venta');

    expect(Devolucion::query()->count())->toBe(0);
});

test('the portal rejects requests while no window is configured', function () {
    PoliticaPosventa::query()->update(['dias_ventana_devolucion' => null]);

    $this->actingAs($this->clienteUsuario)
        ->post(route('cuenta.devoluciones.store'), solicitudDevolucion($this->venta, $this->linea->id))
        ->assertSessionHasErrors('venta');
});

test('a customer cannot request or view returns on another customer sale', function () {
    $intruso = User::factory()->conRol(CatalogoPermisos::ROL_CLIENTE)->create();
    Cliente::factory()->create()->forceFill(['usuario_id' => $intruso->id])->save();

    $this->actingAs($intruso)
        ->post(route('cuenta.devoluciones.store'), solicitudDevolucion($this->venta, $this->linea->id))
        ->assertNotFound();

    $devolucion = solicitarDesdePortal($this);

    $this->actingAs($intruso)->get(route('cuenta.devoluciones.show', $devolucion))->assertForbidden();
    $this->actingAs($intruso)->post(route('cuenta.devoluciones.cancelar', $devolucion))->assertForbidden();
    $this->actingAs($intruso)->get(route('cuenta.devoluciones.index'))
        ->assertInertia(fn ($pagina) => $pagina->component('cuenta/devoluciones/Index')->where('devoluciones', []));
});

test('the same idempotency key creates a single return', function () {
    $datos = solicitudDevolucion($this->venta, $this->linea->id);

    $this->actingAs($this->clienteUsuario)->post(route('cuenta.devoluciones.store'), $datos)->assertSessionHasNoErrors();
    $this->actingAs($this->clienteUsuario)->post(route('cuenta.devoluciones.store'), $datos)->assertSessionHasNoErrors();

    expect(Devolucion::query()->count())->toBe(1);
});

test('customised products follow the configured rule', function () {
    PoliticaPosventa::query()->update(['regla_personalizados' => 'no_admite']);
    $this->mundo->variante->producto->forceFill(['tipo' => TipoProducto::Personalizable])->save();

    $this->actingAs($this->clienteUsuario)
        ->post(route('cuenta.devoluciones.store'), solicitudDevolucion($this->venta, $this->linea->id))
        ->assertSessionHasErrors('lineas.0.linea_venta_id');
});

test('erp users without permission cannot approve or resolve returns', function () {
    $devolucion = solicitarDesdePortal($this);
    $consulta = personalPosventaCon(['posventa.devoluciones.consultar']);

    $this->actingAs($consulta)->get(route('admin.posventa.devoluciones.show', $devolucion))->assertOk();
    $this->actingAs($consulta)->post(route('admin.posventa.devoluciones.aprobar', $devolucion))->assertForbidden();
    $this->actingAs($consulta)->post(route('admin.posventa.devoluciones.resolver', $devolucion), ['resolucion' => 'nota_credito'])->assertForbidden();
});

test('a returns clerk without refund permission cannot refund', function () {
    $devolucion = solicitarDesdePortal($this);
    $erp = $this->mundo->usuario;
    $this->actingAs($erp)->post(route('admin.posventa.devoluciones.aprobar', $devolucion));
    $this->actingAs($erp)->post(route('admin.posventa.devoluciones.recibir', $devolucion), [
        'lineas' => [['linea_devolucion_id' => $devolucion->lineas()->firstOrFail()->id, 'cantidad_recibida' => '1', 'condicion' => 'revendible']],
    ]);
    $agente = personalPosventaCon(['posventa.devoluciones.consultar', 'posventa.devoluciones.resolver', 'comercial.notas_credito.crear']);

    $this->actingAs($agente)
        ->post(route('admin.posventa.devoluciones.resolver', $devolucion), ['resolucion' => 'reembolso', 'pago_id' => $this->pago->id])
        ->assertForbidden();

    expect(NotaCredito::query()->count())->toBe(0)
        ->and($devolucion->fresh()->estado)->toBe(EstadoDevolucion::Recibida);
});

test('evidence photos are private and only downloadable by their owner or authorised staff', function () {
    Storage::fake('local');
    $this->actingAs($this->clienteUsuario)->post(route('cuenta.devoluciones.store'), solicitudDevolucion($this->venta, $this->linea->id, '1', [
        'fotos' => [UploadedFile::fake()->image('pieza.jpg')],
    ]))->assertSessionHasNoErrors();
    $devolucion = Devolucion::query()->sole();
    $evidencia = $devolucion->evidencias()->sole();
    Storage::disk('local')->assertExists($evidencia->ruta);

    $intruso = User::factory()->conRol(CatalogoPermisos::ROL_CLIENTE)->create();
    Cliente::factory()->create()->forceFill(['usuario_id' => $intruso->id])->save();

    $this->actingAs($this->clienteUsuario)->get(route('cuenta.devoluciones.evidencias', [$devolucion, $evidencia]))->assertOk();
    $this->actingAs($intruso)->get(route('cuenta.devoluciones.evidencias', [$devolucion, $evidencia]))->assertForbidden();
    $this->actingAs(personalPosventaCon(['posventa.garantias.consultar']))->get(route('admin.posventa.evidencias.descargar', $evidencia))->assertForbidden();
    $this->actingAs(personalPosventaCon(['posventa.devoluciones.consultar']))->get(route('admin.posventa.evidencias.descargar', $evidencia))->assertOk();
});

test('a replacement returns the received piece to stock and ships a new one without a credit note', function () {
    $devolucion = solicitarDesdePortal($this, '1');
    $erp = $this->mundo->usuario;
    $this->actingAs($erp)->post(route('admin.posventa.devoluciones.aprobar', $devolucion));
    $this->actingAs($erp)->post(route('admin.posventa.devoluciones.recibir', $devolucion), [
        'lineas' => [['linea_devolucion_id' => $devolucion->lineas()->firstOrFail()->id, 'cantidad_recibida' => '1', 'condicion' => 'revendible']],
    ]);

    $this->mundo->paso([], fn () => $this->actingAs($erp)
        ->post(route('admin.posventa.devoluciones.resolver', $devolucion), ['resolucion' => 'reposicion'])
        ->assertSessionHasNoErrors());

    expect(NotaCredito::query()->count())->toBe(0)
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::DevolucionCliente)->count())->toBe(1)
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::SalidaVenta)->count())->toBe(2)
        ->and($devolucion->fresh()->estado)->toBe(EstadoDevolucion::Resuelta);
});
