<?php

use App\Actions\Comercial\CrearNotaCredito;
use App\Actions\Posventa\GestionarGarantias;
use App\Enums\EstadoReclamacionGarantia;
use App\Enums\FuenteGarantia;
use App\Enums\MetodoPago;
use App\Enums\MotivoNotaCredito;
use App\Enums\TipoMovimientoInventario;
use App\Models\Cliente;
use App\Models\Garantia;
use App\Models\MovimientoInventario;
use App\Models\PoliticaGarantiaProducto;
use App\Models\PoliticaPosventa;
use App\Models\ReclamacionGarantia;
use App\Models\Rol;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Str;
use Tests\Feature\Finanzas\MundoFinanciero;

beforeEach(function () {
    $this->mundo = MundoFinanciero::crear();
    PoliticaPosventa::query()->create(['dias_garantia' => 90]);

    $this->clienteUsuario = User::factory()->conRol(CatalogoPermisos::ROL_CLIENTE)->create();
    $this->mundo->cliente->forceFill(['usuario_id' => $this->clienteUsuario->id])->save();

    $pedido = $this->mundo->pedido();
    $this->mundo->cobrar($pedido, 116000, $this->mundo->caja, MetodoPago::Efectivo, 'cobro-g');
    $this->venta = $this->mundo->entregar($pedido);
});

function reclamarDesdePortal(object $prueba, Garantia $garantia): ReclamacionGarantia
{
    $prueba->actingAs($prueba->clienteUsuario)->post(route('cuenta.garantias.store'), [
        'garantia_id' => $garantia->id,
        'cantidad' => '1',
        'descripcion_falla' => 'La luz parpadea al encender.',
        'clave_idempotencia' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors()->assertRedirect();

    return ReclamacionGarantia::query()->latest('id')->firstOrFail();
}

test('a warranty is fixed at sale time and follows the product configuration before the general policy', function () {
    $general = Garantia::query()->where('venta_id', $this->venta->id)->sole();
    expect($general->fuente)->toBe(FuenteGarantia::Politica)->and($general->dias_vigencia)->toBe(90);

    PoliticaGarantiaProducto::query()->forceCreate(['producto_id' => $this->mundo->variante->producto_id, 'dias_vigencia' => 365]);
    $this->actingAs($this->clienteUsuario)->get(route('cuenta.garantias.index'))->assertOk();
    expect($general->fresh()->dias_vigencia)->toBe(90);

    $pedido = $this->mundo->pedido();
    $this->mundo->cobrar($pedido, 116000, $this->mundo->caja, MetodoPago::Efectivo, 'cobro-g2');
    $venta = $this->mundo->entregar($pedido);

    $garantia = Garantia::query()->where('venta_id', $venta->id)->sole();
    expect($garantia->fuente)->toBe(FuenteGarantia::Producto)
        ->and($garantia->dias_vigencia)->toBe(365)
        ->and($garantia->cliente_id)->toBe($this->mundo->cliente->id);
});

test('an expired warranty cannot be claimed', function () {
    $this->actingAs($this->clienteUsuario)->get(route('cuenta.garantias.index'));
    $garantia = Garantia::query()->sole();
    $this->travel(91)->days();

    $this->actingAs($this->clienteUsuario)->post(route('cuenta.garantias.store'), [
        'garantia_id' => $garantia->id,
        'cantidad' => '1',
        'descripcion_falla' => 'Dejó de funcionar.',
        'clave_idempotencia' => (string) Str::uuid(),
    ])->assertSessionHasErrors('garantia');

    expect(ReclamacionGarantia::query()->count())->toBe(0);
});

test('a replacement issues the inventory exit and its cost is only shown with the cost permission', function () {
    $this->actingAs($this->clienteUsuario)->get(route('cuenta.garantias.index'));
    $reclamacion = reclamarDesdePortal($this, Garantia::query()->sole());
    $erp = $this->mundo->usuario;

    $this->actingAs($erp)->post(route('admin.posventa.garantias.diagnosticar', $reclamacion), ['diagnostico' => 'Falla del controlador.'])->assertSessionHasNoErrors();
    $this->actingAs($erp)->post(route('admin.posventa.garantias.resolver', $reclamacion), ['resolucion' => 'reposicion'])->assertSessionHasNoErrors();

    $reclamacion->refresh();
    expect($reclamacion->estado)->toBe(EstadoReclamacionGarantia::Resuelta)
        ->and($reclamacion->costo_centavos)->toBe(40000)
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::SalidaVenta)->count())->toBe(2);

    $sinCostos = personalGarantiasCon(['posventa.garantias.consultar']);
    $this->actingAs($sinCostos)->get(route('admin.posventa.garantias.show', $reclamacion))
        ->assertInertia(fn ($pagina) => $pagina->where('verCostos', false)->missing('reclamacion.costo_centavos'));
    $this->actingAs($erp)->get(route('admin.posventa.garantias.show', $reclamacion))
        ->assertInertia(fn ($pagina) => $pagina->where('reclamacion.costo_centavos', 40000));
    $this->actingAs($this->clienteUsuario)->get(route('cuenta.garantias.show', $reclamacion))
        ->assertInertia(fn ($pagina) => $pagina->missing('reclamacion.costo_centavos'));
});

test('a customer cannot claim or view another customer warranty', function () {
    $this->actingAs($this->clienteUsuario)->get(route('cuenta.garantias.index'));
    $garantia = Garantia::query()->sole();
    $intruso = User::factory()->conRol(CatalogoPermisos::ROL_CLIENTE)->create();
    Cliente::factory()->create()->forceFill(['usuario_id' => $intruso->id])->save();

    $this->actingAs($intruso)->post(route('cuenta.garantias.store'), [
        'garantia_id' => $garantia->id,
        'cantidad' => '1',
        'descripcion_falla' => 'Prueba ajena.',
        'clave_idempotencia' => (string) Str::uuid(),
    ])->assertNotFound();

    $reclamacion = reclamarDesdePortal($this, $garantia);
    $this->actingAs($intruso)->get(route('cuenta.garantias.show', $reclamacion))->assertForbidden();
});

test('a warranty on a sale fully credited (return, ticket cancellation) cannot be claimed', function () {
    $this->actingAs($this->clienteUsuario)->get(route('cuenta.garantias.index'));
    $garantia = Garantia::query()->sole();

    app(CrearNotaCredito::class)->ejecutar($this->venta, MotivoNotaCredito::Devolucion, [
        ['linea_venta_id' => $garantia->linea_venta_id, 'cantidad' => '1', 'revendible' => true],
    ], $this->mundo->usuario, 'cancelacion-garantia');

    expect(app(GestionarGarantias::class)->cantidadReclamable($garantia))->toBe('0.0000');
    $this->actingAs($this->clienteUsuario)->get(route('cuenta.garantias.index'))
        ->assertInertia(fn ($pagina) => $pagina->where('garantias.0.reclamable', false));

    $this->actingAs($this->clienteUsuario)->post(route('cuenta.garantias.store'), [
        'garantia_id' => $garantia->id,
        'cantidad' => '1',
        'descripcion_falla' => 'Dejó de funcionar.',
        'clave_idempotencia' => (string) Str::uuid(),
    ])->assertSessionHasErrors('cantidad');

    expect(ReclamacionGarantia::query()->count())->toBe(0);
});

test('an already replaced unit cannot be replaced again and a credit issued during diagnosis blocks the replacement', function () {
    $this->actingAs($this->clienteUsuario)->get(route('cuenta.garantias.index'));
    $garantia = Garantia::query()->sole();
    $erp = $this->mundo->usuario;

    $primera = reclamarDesdePortal($this, $garantia);
    $this->actingAs($erp)->post(route('admin.posventa.garantias.diagnosticar', $primera), ['diagnostico' => 'Falla.'])->assertSessionHasNoErrors();
    $this->actingAs($erp)->post(route('admin.posventa.garantias.resolver', $primera), ['resolucion' => 'reposicion'])->assertSessionHasNoErrors();

    $this->actingAs($this->clienteUsuario)->post(route('cuenta.garantias.store'), [
        'garantia_id' => $garantia->id,
        'cantidad' => '1',
        'descripcion_falla' => 'Otra vez.',
        'clave_idempotencia' => (string) Str::uuid(),
    ])->assertSessionHasErrors('cantidad');

    // Segunda venta: la reclamación queda en diagnóstico y entre tanto se acredita la línea.
    $pedido = $this->mundo->pedido();
    $this->mundo->cobrar($pedido, 116000, $this->mundo->caja, MetodoPago::Efectivo, 'cobro-g3');
    $venta = $this->mundo->entregar($pedido);
    $otra = Garantia::query()->where('venta_id', $venta->id)->sole();
    $reclamacion = reclamarDesdePortal($this, $otra);
    $this->actingAs($erp)->post(route('admin.posventa.garantias.diagnosticar', $reclamacion), ['diagnostico' => 'Falla.'])->assertSessionHasNoErrors();

    app(CrearNotaCredito::class)->ejecutar($venta, MotivoNotaCredito::Devolucion, [
        ['linea_venta_id' => $otra->linea_venta_id, 'cantidad' => '1', 'revendible' => true],
    ], $erp, 'devolucion-durante-garantia');
    $salidas = MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::SalidaVenta)->count();

    $this->actingAs($erp)->post(route('admin.posventa.garantias.resolver', $reclamacion), ['resolucion' => 'reposicion'])->assertSessionHasErrors('cantidad');

    expect($reclamacion->fresh()->estado)->toBe(EstadoReclamacionGarantia::EnDiagnostico)
        ->and(MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::SalidaVenta)->count())->toBe($salidas);
});

if (! function_exists('personalGarantiasCon')) {
    /**
     * @param  list<string>  $permisos
     */
    function personalGarantiasCon(array $permisos): User
    {
        $nombre = 'prueba_'.Str::lower(Str::random(8));
        Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
            ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

        return User::factory()->conRol($nombre)->create();
    }
}
