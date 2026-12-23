<?php

use App\Enums\EstadoReclamacionGarantia;
use App\Enums\FuenteGarantia;
use App\Enums\MetodoPago;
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
