<?php

use App\Enums\EstadoCotizacionProveedor;
use App\Enums\EstadoOrdenCompra;
use App\Enums\EstadoSolicitudCompra;
use App\Models\Almacen;
use App\Models\CotizacionProveedor;
use App\Models\Impuesto;
use App\Models\Material;
use App\Models\OrdenCompra;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\SolicitudCompra;
use App\Models\User;
use App\Support\Formato;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

if (! function_exists('personalComprasCon')) {
    /**
     * @param  list<string>  $permisos
     */
    function personalComprasCon(array $permisos): User
    {
        $nombre = 'prueba_'.Str::lower(Str::random(8));
        Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
            ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

        return User::factory()->conRol($nombre)->create();
    }
}

beforeEach(function () {
    Storage::fake('local');
    $this->almacen = Almacen::factory()->create();
    $this->material = Material::factory()->create();
    $this->proveedor = Proveedor::factory()->create();
    $this->otroProveedor = Proveedor::factory()->create();
    $this->impuesto = Impuesto::factory()->create(['tasa' => '0.160000']);

    $this->solicitante = personalComprasCon(['compras.solicitudes.consultar', 'compras.solicitudes.crear']);
    $this->aprobador = personalComprasCon(['compras.solicitudes.consultar', 'compras.solicitudes.aprobar']);
    $this->comprador = personalComprasCon([
        'compras.solicitudes.consultar', 'compras.cotizaciones.consultar', 'compras.cotizaciones.gestionar',
        'compras.ordenes.consultar', 'compras.ordenes.gestionar', 'compras.ordenes.cancelar',
    ]);
});

function solicitudEnviada(object $contexto): SolicitudCompra
{
    $contexto->actingAs($contexto->solicitante)
        ->post(route('admin.compras.solicitudes.store'), [
            'almacen_id' => $contexto->almacen->id,
            'justificacion' => 'Reposición de hilo',
            'lineas' => [['articulo_inventario_id' => $contexto->material->articulo_inventario_id, 'cantidad' => '100']],
        ])
        ->assertSessionHasNoErrors();

    $solicitud = SolicitudCompra::query()->latest('id')->firstOrFail();

    $contexto->actingAs($contexto->solicitante)
        ->post(route('admin.compras.solicitudes.enviar', $solicitud))
        ->assertSessionHasNoErrors();

    return $solicitud->fresh();
}

/**
 * @param  array<string, mixed>  $cambios
 */
function cotizar(object $contexto, SolicitudCompra $solicitud, Proveedor $proveedor, string $precio, array $cambios = []): CotizacionProveedor
{
    $contexto->actingAs($contexto->comprador)
        ->post(route('admin.compras.cotizaciones.store'), [
            'proveedor_id' => $proveedor->id,
            'solicitud_compra_id' => $solicitud->id,
            'fecha_cotizacion' => now()->toDateString(),
            'vigente_hasta' => now()->addDays(15)->toDateString(),
            'lineas' => [[
                'articulo_inventario_id' => $contexto->material->articulo_inventario_id,
                'linea_solicitud_compra_id' => $solicitud->lineas()->value('id'),
                'cantidad' => '100',
                'costo_unitario' => $precio,
                'impuesto_id' => $contexto->impuesto->id,
            ]],
            ...$cambios,
        ])
        ->assertSessionHasNoErrors();

    return CotizacionProveedor::query()->latest('id')->firstOrFail();
}

test('a request goes through approval and converts into a purchase order without duplicating data', function () {
    $solicitud = solicitudEnviada($this);

    expect($solicitud->folio)->toStartWith('SC-')
        ->and($solicitud->estado)->toBe(EstadoSolicitudCompra::Enviada);

    $this->actingAs($this->solicitante)
        ->post(route('admin.compras.solicitudes.aprobar', $solicitud))
        ->assertForbidden();

    $this->actingAs($this->aprobador)
        ->post(route('admin.compras.solicitudes.aprobar', $solicitud))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->comprador)
        ->post(route('admin.compras.solicitudes.convertir', $solicitud), [
            'proveedor_id' => $this->proveedor->id,
            'fecha_emision' => now()->toDateString(),
        ])
        ->assertSessionHasNoErrors();

    $orden = OrdenCompra::query()->sole();

    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitudCompra::Convertida)
        ->and($orden->solicitud_compra_id)->toBe($solicitud->id)
        ->and($orden->estado)->toBe(EstadoOrdenCompra::Borrador)
        ->and($orden->lineas()->sole()->cantidad)->toBe('100.0000');
});

test('a rejected request keeps the reason and cannot be converted', function () {
    $solicitud = solicitudEnviada($this);

    $this->actingAs($this->aprobador)
        ->post(route('admin.compras.solicitudes.rechazar', $solicitud), ['motivo' => 'Hay existencia suficiente'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->comprador)
        ->post(route('admin.compras.solicitudes.convertir', $solicitud), [
            'proveedor_id' => $this->proveedor->id,
            'fecha_emision' => now()->toDateString(),
        ])
        ->assertSessionHasErrors();

    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitudCompra::Rechazada)
        ->and($solicitud->fresh()->motivo_rechazo)->toBe('Hay existencia suficiente')
        ->and(OrdenCompra::query()->count())->toBe(0);
});

test('quotes are compared, the winner generates the order and a cancelled order reverts the chain', function () {
    $solicitud = solicitudEnviada($this);
    $cara = cotizar($this, $solicitud, $this->proveedor, '0.50');
    $barata = cotizar($this, $solicitud, $this->otroProveedor, '0.35');

    expect($barata->total_centavos)->toBe(4060)
        ->and($barata->folio)->toStartWith('CP-');

    $this->actingAs($this->comprador)
        ->get(route('admin.compras.solicitudes.comparativo', $solicitud))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->has('cotizaciones', 2)
            ->where('cotizaciones.0.id', $barata->id)
            ->where("cotizaciones.0.precios.{$this->material->articulo_inventario_id}.es_mejor", true));

    $this->actingAs($this->comprador)
        ->post(route('admin.compras.cotizaciones.seleccionar', $barata))
        ->assertSessionHasNoErrors();

    expect($barata->fresh()->estado)->toBe(EstadoCotizacionProveedor::Seleccionada)
        ->and($cara->fresh()->estado)->toBe(EstadoCotizacionProveedor::Descartada);

    $this->actingAs($this->aprobador)->post(route('admin.compras.solicitudes.aprobar', $solicitud));

    $this->actingAs($this->comprador)
        ->post(route('admin.compras.cotizaciones.orden', $barata), ['fecha_emision' => now()->toDateString()])
        ->assertSessionHasNoErrors();

    $orden = OrdenCompra::query()->sole();

    expect($orden->proveedor_id)->toBe($this->otroProveedor->id)
        ->and($orden->solicitud_compra_id)->toBe($solicitud->id)
        ->and($orden->lineas()->sole()->costo_unitario)->toBe('35.000000')
        ->and($barata->fresh()->estado)->toBe(EstadoCotizacionProveedor::Convertida)
        ->and($barata->fresh()->orden_compra_id)->toBe($orden->id)
        ->and($solicitud->fresh()->estado)->toBe(EstadoSolicitudCompra::Convertida);

    $this->actingAs($this->comprador)
        ->post(route('admin.compras.ordenes.cancelar', $orden), ['motivo' => 'Proveedor sin existencia'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($barata->fresh()->estado)->toBe(EstadoCotizacionProveedor::Seleccionada)
        ->and($barata->fresh()->orden_compra_id)->toBeNull()
        ->and($solicitud->fresh()->estado)->toBe(EstadoSolicitudCompra::Aprobada);
});

test('expired quotes cannot be selected', function () {
    $solicitud = solicitudEnviada($this);
    $cotizacion = cotizar($this, $solicitud, $this->proveedor, '0.50', [
        'fecha_cotizacion' => now(Formato::zonaHoraria())->subDays(30)->toDateString(),
        'vigente_hasta' => now(Formato::zonaHoraria())->subDay()->toDateString(),
    ]);

    $this->actingAs($this->comprador)
        ->post(route('admin.compras.cotizaciones.seleccionar', $cotizacion))
        ->assertSessionHasErrors();

    expect($cotizacion->fresh()->estado)->toBe(EstadoCotizacionProveedor::Recibida);
});

test('quoted prices are only sent to users allowed to see acquisition prices', function () {
    $solicitud = solicitudEnviada($this);
    cotizar($this, $solicitud, $this->proveedor, '0.50');
    $consultor = personalComprasCon(['compras.cotizaciones.consultar']);

    $this->actingAs($consultor)
        ->get(route('admin.compras.cotizaciones.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('verPrecios', false)
            ->where('cotizaciones.data.0.total_centavos', null));

    $this->actingAs($consultor)
        ->get(route('admin.compras.solicitudes.comparativo', $solicitud))
        ->assertForbidden();

    $this->actingAs($consultor)
        ->post(route('admin.compras.cotizaciones.store'), [])
        ->assertForbidden();

    $conPrecios = personalComprasCon(['compras.cotizaciones.consultar', 'compras.precios.consultar']);

    $this->actingAs($conPrecios)
        ->get(route('admin.compras.cotizaciones.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('cotizaciones.data.0.total_centavos', 5800));
});

test('the quote file is stored privately and downloaded only with permission', function () {
    $solicitud = solicitudEnviada($this);
    $cotizacion = cotizar($this, $solicitud, $this->proveedor, '0.50', [
        'archivo' => UploadedFile::fake()->create('cotizacion.pdf', 120, 'application/pdf'),
    ]);

    expect($cotizacion->archivo_ruta)->toStartWith("cotizaciones-proveedor/{$cotizacion->id}/")
        ->and($cotizacion->archivo_nombre)->toBe('cotizacion.pdf');
    Storage::disk('local')->assertExists($cotizacion->archivo_ruta);

    $this->actingAs($this->comprador)
        ->get(route('admin.compras.cotizaciones.archivo', $cotizacion))
        ->assertOk()
        ->assertDownload('cotizacion.pdf');

    $this->actingAs($this->solicitante)
        ->get(route('admin.compras.cotizaciones.archivo', $cotizacion))
        ->assertForbidden();

    // El PDF trae los precios del proveedor: consultar cotizaciones no basta.
    $sinPrecios = personalComprasCon(['compras.cotizaciones.consultar']);
    $this->actingAs($sinPrecios)
        ->get(route('admin.compras.cotizaciones.archivo', $cotizacion))
        ->assertForbidden();
    $this->actingAs(personalComprasCon(['compras.cotizaciones.consultar', 'compras.precios.consultar']))
        ->get(route('admin.compras.cotizaciones.archivo', $cotizacion))
        ->assertOk();
});
