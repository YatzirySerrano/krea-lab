<?php

use App\Enums\MetodoPago;
use App\Enums\TipoMetodoEnvio;
use App\Models\Coleccion;
use App\Models\Empleado;
use App\Models\Maquina;
use App\Models\MetodoEnvio;
use App\Models\OrdenCompra;
use App\Models\PaginaContenido;
use App\Models\Promocion;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\SolicitudCompra;
use App\Models\User;
use App\Support\Configuracion\DefinicionesConfiguracion;
use App\Support\Permisos\CatalogoPermisos;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Rutas;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Finanzas\Escenarios;
use Tests\Feature\PuntoVenta\MundoMostrador;

/**
 * Permisos que dan acceso a costos, márgenes, precios de compra, sueldos o datos personales sensibles.
 * El rol restringido de esta prueba tiene todo el catálogo salvo estos.
 *
 * @var list<string>
 */
const PERMISOS_CON_DATOS_SENSIBLES = [
    'comercial.costos.consultar',
    'comercial.margenes.consultar',
    'catalogo.productos.consultar_costos',
    'inventario.costos.consultar',
    'compras.precios.consultar',
    'compras.ordenes.gestionar',
    'produccion.costos.consultar',
    'produccion.tarifas.editar',
    'maquinaria.maquinas.administrar',
    'maquinaria.mantenimientos.registrar',
    'finanzas.reportes.consultar',
    'personal.datos_sensibles.consultar',
    'personal.compensaciones.consultar',
    'personal.compensaciones.gestionar',
];

/**
 * Claves de props que no deben llegar con valor a quien no tiene los permisos anteriores.
 */
const PATRON_CLAVE_SENSIBLE = '/costo|margen|utilidad|sueldo|salario|precio_compra|precio_adquisicion|^curp$|^rfc$|^nss$|fecha_nacimiento|domicilio|contacto_emergencia|password|secret|llave_privada|private_key|api_key/i';

/**
 * Claves que coinciden con el patrón pero son públicas por diseño (precio cobrado al cliente) o banderas.
 *
 * @var list<string>
 */
const CLAVES_PUBLICAS = [
    'costo_envio', 'costo_envio_centavos', 'costo_adicional', 'costo_adicional_centavos', 'envio_costo_centavos',
];

/**
 * Rutas cuyas claves sensibles son legítimas para el permiso que las abre (justificación en docs/SECURITY.md §4):
 * el RFC de clientes y proveedores es un dato fiscal del expediente comercial y de compras, distinto del RFC de un
 * empleado (que exige `personal.datos_sensibles.consultar`).
 *
 * @var array<string, list<string>>
 */
const EXCEPCIONES_POR_RUTA = [
    'admin.compras.proveedores.index' => ['proveedores.data.*.rfc'],
    'admin.compras.proveedores.show' => ['proveedor.rfc'],
    'admin.compras.proveedores.edit' => ['proveedor.rfc'],
    'admin.comercial.clientes.show' => ['cliente.rfc'],
    'admin.comercial.clientes.edit' => ['cliente.rfc'],
    'admin.comercial.ventas.show' => ['venta.cliente.rfc'],
    'admin.comercial.ventas.comprobante' => ['venta.cliente.rfc'],
];

/**
 * @return list<string>
 */
function buscarClavesSensibles(mixed $valor, string $ruta = ''): array
{
    if (! is_array($valor)) {
        return [];
    }

    $encontradas = [];

    foreach ($valor as $clave => $contenido) {
        $camino = $ruta === '' ? (string) $clave : "{$ruta}.{$clave}";

        if (is_string($clave)
            && preg_match(PATRON_CLAVE_SENSIBLE, $clave)
            && ! in_array(Str::snake($clave), CLAVES_PUBLICAS, true)
            && tieneValorReal($contenido)) {
            $encontradas[] = $camino;

            continue;
        }

        array_push($encontradas, ...buscarClavesSensibles($contenido, $camino));
    }

    return $encontradas;
}

/**
 * Un valor escalar no vacío, o un arreglo con al menos uno (las banderas booleanas no son datos).
 */
function tieneValorReal(mixed $valor): bool
{
    if (is_array($valor)) {
        foreach ($valor as $contenido) {
            if (tieneValorReal($contenido)) {
                return true;
            }
        }

        return false;
    }

    return ! in_array($valor, [null, false, true, ''], true);
}

/**
 * Sustituye índices numéricos por `*` para agrupar hallazgos de listas.
 */
function normalizarCamino(string $camino): string
{
    return (string) preg_replace('/\.\d+(?=\.|$)/', '.*', $camino);
}

/**
 * @return list<array<string, mixed>>|null combinaciones de parámetros, o null si falta algún dato
 */
function parametrosDeRuta(Route $ruta): ?array
{
    $nombres = $ruta->parameterNames();

    if ($nombres === []) {
        return [[]];
    }

    if ($nombres === ['grupo']) {
        return array_map(fn (string $grupo): array => ['grupo' => $grupo], array_keys(DefinicionesConfiguracion::grupos()));
    }

    $tipos = [];

    foreach ($ruta->signatureParameters(['subClass' => Model::class]) as $parametro) {
        $tipo = $parametro->getType();

        if ($tipo instanceof ReflectionNamedType) {
            $tipos[$parametro->getName()] = $tipo->getName();
        }
    }

    $valores = [];

    foreach ($nombres as $nombre) {
        $clase = $tipos[$nombre] ?? null;

        if ($clase === null || ! is_subclass_of($clase, Model::class)) {
            return null;
        }

        $modelo = $clase::query()->latest($clase::query()->getModel()->getKeyName())->first();

        if ($modelo === null) {
            return null;
        }

        $valores[$nombre] = $modelo;
    }

    return [$valores];
}

/**
 * Props de la carga inicial y, si las hay, de las props diferidas (recarga parcial).
 *
 * @return array<string, mixed>|null
 */
function propsInertia(TestResponse $respuesta, string $url): ?array
{
    if ($respuesta->getStatusCode() !== 200 || ! is_object($respuesta->original) || ! method_exists($respuesta->original, 'getData')) {
        return null;
    }

    $pagina = $respuesta->original->getData()['page'] ?? null;

    if (! is_array($pagina)) {
        return null;
    }

    $props = $pagina['props'];
    $diferidas = array_merge(...array_values($pagina['deferredProps'] ?? []));

    if ($diferidas !== []) {
        $parcial = test()->get($url, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) ($pagina['version'] ?? ''),
            'X-Inertia-Partial-Component' => $pagina['component'],
            'X-Inertia-Partial-Data' => implode(',', $diferidas),
        ]);

        if ($parcial->getStatusCode() === 200) {
            $props = array_merge($props, $parcial->json('props') ?? []);
        }
    }

    return $props;
}

/**
 * Visita como `$usuario` cada ruta GET con middleware `erp` y busca claves sensibles en sus props.
 *
 * @return array{visitadas: int, fugas: list<string>, sin_datos: list<string>}
 */
function escanearRutasErp(User $usuario): array
{
    test()->actingAs($usuario);
    $fugas = [];
    $visitadas = 0;
    $sinDatos = [];

    foreach (Rutas::getRoutes()->getRoutes() as $ruta) {
        if (! in_array('GET', $ruta->methods(), true) || ! in_array('erp', $ruta->gatherMiddleware(), true)) {
            continue;
        }

        $combinaciones = parametrosDeRuta($ruta);

        if ($combinaciones === null) {
            $sinDatos[] = (string) $ruta->getName();

            continue;
        }

        foreach ($combinaciones as $parametros) {
            $url = route((string) $ruta->getName(), $parametros);
            $props = propsInertia(test()->get($url), $url);

            if ($props === null) {
                continue;
            }

            $visitadas++;
            $permitidas = EXCEPCIONES_POR_RUTA[$ruta->getName()] ?? [];

            foreach (array_unique(array_map(normalizarCamino(...), buscarClavesSensibles($props))) as $camino) {
                if (! in_array($camino, $permitidas, true)) {
                    $fugas[] = "{$ruta->getName()}: {$camino}";
                }
            }
        }
    }

    if (getenv('REPORTE_FUGAS')) {
        fwrite(STDERR, "\nVisitadas: {$visitadas}\nSin datos: ".implode(', ', $sinDatos)."\nFugas:\n".implode("\n", array_unique($fugas))."\n");
    }

    return ['visitadas' => $visitadas, 'fugas' => array_values(array_unique($fugas)), 'sin_datos' => $sinDatos];
}

function usuarioSinDatosSensibles(): User
{
    $nombreRol = 'restringido_'.Str::lower(Str::random(6));
    $permisos = array_values(array_diff(array_keys(CatalogoPermisos::permisos()), PERMISOS_CON_DATOS_SENSIBLES));
    Rol::query()->create(['name' => $nombreRol, 'guard_name' => 'web', 'etiqueta' => $nombreRol])->syncPermissions($permisos);

    return User::factory()->conRol($nombreRol)->create();
}

afterEach(fn () => Carbon::setTestNow());

test('a role without cost, margin, purchase price, salary or sensitive data permissions receives none of them in ERP props', function (Closure $preparar) {
    $mostrador = MundoMostrador::crear();
    $preparar($mostrador);

    $resultado = escanearRutasErp(usuarioSinDatosSensibles());

    expect($resultado['visitadas'])->toBeGreaterThan(100)
        ->and($resultado['fugas'])->toBe([]);
})->with([
    'counter sale, delivered order and catalog data' => [function (MundoMostrador $mostrador): void {
        $mundo = $mostrador->finanzas;
        $mostrador->vender($mostrador->abrir(), MundoMostrador::efectivo(116_000));
        $pedido = $mundo->pedido();
        $mundo->cobrar($pedido, 116_000, $mundo->banco, MetodoPago::Transferencia, (string) Str::uuid());
        $mundo->entregar($pedido);
        $mundo->cliente->forceFill(['rfc' => 'XEXX010101000'])->save();
        $proveedor = Proveedor::factory()->create(['rfc' => 'XAXX010101000']);
        OrdenCompra::factory()->create(['proveedor_id' => $proveedor->id, 'almacen_id' => $mundo->almacen->id]);
        Empleado::factory()->create(['curp' => 'XAXX010101HDFXXX09', 'nss' => '12345678901']);
        Maquina::factory()->create(['costo_adquisicion_centavos' => 4_500_000]);
        Coleccion::factory()->create();
        PaginaContenido::factory()->create();
        Promocion::factory()->create();
    }],
    'return with refund and credit note' => [fn (MundoMostrador $mostrador) => Escenarios::reembolsoTotalPorDevolucion($mostrador->finanzas)],
    'purchase order received' => [fn (MundoMostrador $mostrador) => Escenarios::recepcionDeMateriales($mostrador->finanzas)],
    'purchase request with supplier quote, customer quote, stock count and shipping method' => [function (MundoMostrador $mostrador): void {
        $mundo = $mostrador->finanzas;
        $proveedor = Proveedor::factory()->create();
        test()->actingAs($mundo->usuario)->post(route('admin.compras.solicitudes.store'), [
            'almacen_id' => $mundo->almacen->id,
            'justificacion' => 'Reposición',
            'lineas' => [['articulo_inventario_id' => $mundo->filamento->articulo_inventario_id, 'cantidad' => '100']],
        ])->assertSessionHasNoErrors();
        $solicitud = SolicitudCompra::query()->latest('id')->firstOrFail();
        test()->post(route('admin.compras.solicitudes.enviar', $solicitud))->assertSessionHasNoErrors();
        test()->post(route('admin.compras.cotizaciones.store'), [
            'proveedor_id' => $proveedor->id,
            'solicitud_compra_id' => $solicitud->id,
            'fecha_cotizacion' => now()->toDateString(),
            'vigente_hasta' => now()->addDays(15)->toDateString(),
            'lineas' => [[
                'articulo_inventario_id' => $mundo->filamento->articulo_inventario_id,
                'linea_solicitud_compra_id' => $solicitud->lineas()->value('id'),
                'cantidad' => '100',
                'costo_unitario' => '0.45',
                'impuesto_id' => $mundo->iva->id,
            ]],
        ])->assertSessionHasNoErrors();
        test()->post(route('admin.comercial.cotizaciones.store'), [
            'cliente_id' => $mundo->cliente->id,
            'titulo' => 'Letrero',
            'vigente_hasta' => now()->addDays(15)->toDateString(),
            'lineas' => [['variante_producto_id' => $mundo->variante->id, 'cantidad' => '2']],
        ])->assertSessionHasNoErrors();
        test()->post(route('admin.inventario.conteos.store'), ['almacen_id' => $mundo->almacen->id])->assertSessionHasNoErrors();
        MetodoEnvio::query()->forceCreate(['nombre' => 'Recoger', 'clave' => 'recoger', 'tipo' => TipoMetodoEnvio::RecogerEnTienda, 'activo' => true, 'orden' => 0]);
    }],
    'paid order in production' => [fn (MundoMostrador $mostrador) => Escenarios::pedidoPagadoAntesDeFabricar($mostrador->finanzas)],
]);

test('the scan detects sensitive props when the user does hold those permissions', function () {
    $mostrador = MundoMostrador::crear();
    Maquina::factory()->create(['costo_adquisicion_centavos' => 4_500_000]);
    Empleado::factory()->create(['curp' => 'XAXX010101HDFXXX09']);

    $resultado = escanearRutasErp($mostrador->finanzas->usuario);

    expect(collect($resultado['fugas'])->contains(fn (string $fuga): bool => str_contains($fuga, 'costo')))->toBeTrue();
});
