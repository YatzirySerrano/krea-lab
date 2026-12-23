<?php

use App\Enums\TipoMovimientoInventario;
use App\Models\Almacen;
use App\Models\CategoriaProducto;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Inventario\ServicioInventario;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Support\Facades\File;

require_once __DIR__.'/AyudasNavegador.php';

/*
| Capturas de pantalla para revisión visual EXTERNA (una persona las revisa; los agentes no interpretan imágenes).
|
| Excluidas de la corrida normal. Ejecutar:  vendor/bin/pest tests/Browser/CapturasTest.php --group=capturas
| Una sola página:                           ... --group=capturas --filter='usuario detalle'
| Solo un área:                              ... --group=capturas --filter='tienda|portal'
|
| Salida: storage/capturas/<YYYY-MM-DD>/<pagina>__<ancho>x<alto>__<tema>.png + INDICE.md (carpeta ignorada por git).
| Resoluciones 390, 768 y 1440 px. Temas: claro y oscuro en el ERP; tienda, portal y autenticación en claro.
|
| Verificación automática por captura: sin errores de JavaScript ni de consola y sin desbordamiento horizontal.
| En tienda, portal y autenticación un desbordamiento falla la prueba; en el ERP se anota en el índice
| (columna «Desborde») para que lo revise el dueño del módulo.
|
| Para agregar páginas: dataset `paginas` (escenarios con datos) o `paginas_erp` (rutas sin parámetros).
*/

pest()->group('capturas');

const RESOLUCIONES_CAPTURA = [[390, 844], [768, 1024], [1440, 900]];

const TEMAS_CAPTURA = ['claro' => 'light', 'oscuro' => 'dark'];

function carpetaCapturas(): string
{
    return storage_path('capturas/'.now('America/Mexico_City')->format('Y-m-d'));
}

/**
 * Personal con 2FA confirmada para las páginas del ERP.
 */
function administradorParaCapturas(): User
{
    return User::factory()->conRol('administrador')->create([
        'name' => 'Administración KREA',
        'email' => 'administracion@example.test',
    ]);
}

/**
 * Superadministración (todos los permisos) para recorrer cada pantalla del ERP.
 */
function superadministradorParaCapturas(): User
{
    return User::factory()->conRol(CatalogoPermisos::ROL_SUPERADMINISTRADOR)->create([
        'name' => 'Superadministración KREA',
        'email' => 'superadministracion@example.test',
    ]);
}

function clienteParaCapturas(): User
{
    $cliente = User::factory()->create(['name' => 'Cliente de prueba', 'email' => 'cliente@example.test']);
    $cliente->assignRole(CatalogoPermisos::ROL_CLIENTE);

    return $cliente;
}

/**
 * Área de la página según su ruta: decide temas y si un desbordamiento falla la prueba.
 */
function areaDeCaptura(string $ruta): string
{
    return match (true) {
        str_starts_with($ruta, '/admin') => 'erp',
        str_starts_with($ruta, '/cuenta'), str_starts_with($ruta, '/settings') => 'portal',
        default => 'tienda',
    };
}

/**
 * Registra en el índice las capturas de una página y regenera INDICE.md (re-ejecutar una página la reemplaza).
 *
 * @param  list<array{archivo: string, pagina: string, url: string, area: string, resolucion: string, tema: string, desborde: bool}>  $filas
 */
function registrarEnIndice(string $pagina, array $filas): void
{
    $carpeta = carpetaCapturas();
    $rutaJson = $carpeta.'/.indice.json';

    /** @var array<string, list<array{archivo: string, pagina: string, url: string, area?: string, resolucion: string, tema: string, desborde?: bool}>> $indice */
    $indice = File::exists($rutaJson) ? json_decode(File::get($rutaJson), true) : [];
    $indice[$pagina] = $filas;
    ksort($indice);
    File::put($rutaJson, json_encode($indice, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    $todas = array_merge(...array_values($indice));
    $conDesborde = array_values(array_filter($todas, fn (array $fila): bool => $fila['desborde'] ?? false));

    $lineas = [
        '# Capturas '.basename($carpeta),
        '',
        'Generadas por `tests/Browser/CapturasTest.php` (Chromium headless, Playwright) para revisión visual externa.',
        'Las URLs corresponden al servidor de pruebas efímero; los datos son de fábrica (base en memoria).',
        'Cada captura se verificó automáticamente: sin errores de JavaScript ni de consola. Los agentes no evalúan',
        'las imágenes: la revisión visual es humana.',
        '',
        '- Páginas: '.count($indice).' · capturas: '.count($todas).' · con desbordamiento horizontal: '.count($conDesborde),
        '',
        '| Archivo | Página | Área | URL | Resolución | Tema | Desborde |',
        '| --- | --- | --- | --- | --- | --- | --- |',
    ];

    foreach ($todas as $fila) {
        $area = $fila['area'] ?? areaDeCaptura($fila['url']);
        $desborde = ($fila['desborde'] ?? false) ? 'sí' : 'no';
        $lineas[] = "| `{$fila['archivo']}` | {$fila['pagina']} | {$area} | `{$fila['url']}` | {$fila['resolucion']} | {$fila['tema']} | {$desborde} |";
    }

    File::put($carpeta.'/INDICE.md', implode("\n", $lineas)."\n");
}

/**
 * Visita la URL en cada tema del área y guarda una captura por resolución.
 *
 * @param  (Closure(): void)|null  $alTerminar
 */
function capturarPagina(object $prueba, string $pagina, string $url, ?Closure $alTerminar = null): void
{
    $carpeta = carpetaCapturas();
    File::ensureDirectoryExists($carpeta);

    $ruta = parse_url($url, PHP_URL_PATH) ?: '/';
    $area = areaDeCaptura($ruta);
    $temas = $area === 'erp' ? TEMAS_CAPTURA : ['claro' => 'light'];
    $filas = [];

    try {
        foreach ($temas as $tema => $valorCookie) {
            // La cookie la lee el servidor (clase `dark` en <html>) y el esquema de color, el script del cliente.
            $prueba->withUnencryptedCookie('appearance', $valorCookie);

            $navegador = visit($url);
            $navegador = $valorCookie === 'dark' ? $navegador->inDarkMode() : $navegador->inLightMode();

            $navegador->assertScript('document.querySelector("#app")?.children.length > 0')
                ->assertScript('document.documentElement.classList.contains("dark")', $valorCookie === 'dark')
                ->assertNoJavaScriptErrors()
                ->assertNoConsoleLogs();

            foreach (RESOLUCIONES_CAPTURA as [$ancho, $alto]) {
                $archivo = "{$pagina}__{$ancho}x{$alto}__{$tema}.png";
                $temporal = 'captura-temporal__'.str_replace('.png', '', $archivo);

                $navegador->resize($ancho, $alto)->wait(0.3);
                $desborde = $navegador->script('document.documentElement.scrollWidth > window.innerWidth') === true;

                if ($area !== 'erp') {
                    expect($desborde)->toBeFalse("Desbordamiento horizontal en {$pagina} a {$ancho} px");
                }

                $navegador->screenshot(fullPage: true, filename: $temporal);

                expect(File::move(base_path("tests/Browser/Screenshots/{$temporal}.png"), "{$carpeta}/{$archivo}"))->toBeTrue();

                $filas[] = [
                    'archivo' => $archivo,
                    'pagina' => $pagina,
                    'url' => $ruta,
                    'area' => $area,
                    'resolucion' => "{$ancho}x{$alto}",
                    'tema' => $tema,
                    'desborde' => $desborde,
                ];
            }

            $navegador->assertNoJavaScriptErrors();
        }
    } finally {
        if ($alTerminar !== null) {
            $alTerminar();
        }
    }

    registrarEnIndice($pagina, $filas);

    expect($filas)->toHaveCount(count(RESOLUCIONES_CAPTURA) * count($temas));
}

test('captura', function (string $pagina, Closure $preparar) {
    /** @var array{url: string, usuario: User|null, alTerminar?: Closure(): void} $escenario */
    $escenario = $preparar();

    if ($escenario['usuario'] !== null) {
        $this->actingAs($escenario['usuario']);
    }

    capturarPagina($this, $pagina, $escenario['url'], $escenario['alTerminar'] ?? null);
})->with('paginas');

test('captura erp', function (string $ruta) {
    $this->actingAs(superadministradorParaCapturas());

    capturarPagina($this, 'erp-'.str_replace(['admin.', '.'], ['', '-'], $ruta), route($ruta));
})->with('paginas_erp');

dataset('paginas', [
    'login' => ['login', fn () => ['url' => route('login'), 'usuario' => null]],
    'register' => ['register', fn () => ['url' => route('register'), 'usuario' => null]],
    'tienda inicio' => ['tienda-inicio', fn () => ['url' => route('home'), 'usuario' => null]],
    'cuenta inicio' => ['cuenta-inicio', fn () => ['url' => route('cuenta.inicio'), 'usuario' => clienteParaCapturas()]],
    'admin panel' => ['admin-panel', fn () => ['url' => route('admin.panel'), 'usuario' => administradorParaCapturas()]],
    'usuarios index' => ['usuarios-index', function () {
        $administrador = administradorParaCapturas();
        User::factory()->conRol('ventas')->create(['name' => 'Persona de ventas', 'email' => 'ventas@example.test']);
        User::factory()->conRol('inventario')->inactivo()->create(['name' => 'Persona de inventario', 'email' => 'inventario@example.test']);
        clienteParaCapturas();

        return ['url' => route('admin.usuarios.index'), 'usuario' => $administrador];
    }],
    'usuario detalle' => ['usuario-detalle', function () {
        $administrador = administradorParaCapturas();
        $usuario = User::factory()->conRol('ventas')->create(['name' => 'Persona de ventas', 'email' => 'ventas@example.test']);

        return ['url' => route('admin.usuarios.show', $usuario), 'usuario' => $administrador];
    }],
    'usuario crear' => ['usuario-crear', fn () => ['url' => route('admin.usuarios.create'), 'usuario' => administradorParaCapturas()]],
    'roles index' => ['roles-index', fn () => ['url' => route('admin.roles.index'), 'usuario' => administradorParaCapturas()]],
    'rol crear' => ['rol-crear', fn () => ['url' => route('admin.roles.create'), 'usuario' => administradorParaCapturas()]],
    'rol sistema' => ['rol-sistema', function () {
        $rolSistema = Rol::query()->where('name', CatalogoPermisos::ROL_SUPERADMINISTRADOR)->firstOrFail();

        return ['url' => route('admin.roles.edit', $rolSistema), 'usuario' => administradorParaCapturas()];
    }],
    'auditoria index' => ['auditoria-index', function () {
        $administrador = administradorParaCapturas();
        $registrador = app(RegistradorAuditoria::class);
        $registrador->registrar('crear', 'seguridad', valoresNuevos: ['nombre' => 'Rol de prueba'], usuario: $administrador);
        $registrador->registrar('editar', 'configuracion', valoresAnteriores: ['nombre_comercial' => 'Anterior'], valoresNuevos: ['nombre_comercial' => 'Nuevo'], usuario: $administrador);

        return ['url' => route('admin.auditoria.index'), 'usuario' => $administrador];
    }],
    'auditoria detalle' => ['auditoria-detalle', function () {
        $administrador = administradorParaCapturas();
        $registro = app(RegistradorAuditoria::class)->registrar(
            'editar',
            'configuracion',
            valoresAnteriores: ['nombre_comercial' => 'Anterior'],
            valoresNuevos: ['nombre_comercial' => 'Nuevo', 'llave_privada' => 'no-se-guarda'],
            usuario: $administrador,
        );

        return ['url' => route('admin.auditoria.show', $registro), 'usuario' => $administrador];
    }],
    'configuracion empresa' => ['configuracion-empresa', fn () => ['url' => route('admin.configuracion.edit', 'empresa'), 'usuario' => administradorParaCapturas()]],
    'configuracion indice' => ['configuracion-indice', fn () => ['url' => route('admin.configuracion.index'), 'usuario' => administradorParaCapturas()]],
    'unidades medida' => ['unidades-medida', fn () => ['url' => route('admin.configuracion.unidades.index'), 'usuario' => administradorParaCapturas()]],
    'impuestos' => ['impuestos', fn () => ['url' => route('admin.configuracion.impuestos.index'), 'usuario' => administradorParaCapturas()]],
    'folios' => ['folios', fn () => ['url' => route('admin.configuracion.folios.index'), 'usuario' => administradorParaCapturas()]],
    'notificaciones' => ['notificaciones', fn () => ['url' => route('admin.notificaciones.index'), 'usuario' => administradorParaCapturas()]],
    'productos index' => ['productos-index', function () {
        VarianteProducto::factory()->count(3)->create();

        return ['url' => route('admin.catalogo.productos.index'), 'usuario' => administradorParaCapturas()];
    }],
    'producto crear' => ['producto-crear', fn () => ['url' => route('admin.catalogo.productos.create'), 'usuario' => administradorParaCapturas()]],
    'producto editar' => ['producto-editar', function () {
        $variante = VarianteProducto::factory()->create();

        return ['url' => route('admin.catalogo.productos.edit', $variante->producto_id), 'usuario' => administradorParaCapturas()];
    }],
    'categorias' => ['categorias', function () {
        CategoriaProducto::factory()->count(2)->create();

        return ['url' => route('admin.catalogo.categorias.index'), 'usuario' => administradorParaCapturas()];
    }],
    'materiales index' => ['materiales-index', function () {
        Material::factory()->count(3)->create();

        return ['url' => route('admin.inventario.materiales.index'), 'usuario' => administradorParaCapturas()];
    }],
    'material detalle' => ['material-detalle', function () {
        $material = Material::factory()->create();
        app(ServicioInventario::class)->registrar(
            $material->articulo, Almacen::factory()->create(), TipoMovimientoInventario::InventarioInicial, '500', '35',
        );

        return ['url' => route('admin.inventario.materiales.show', $material), 'usuario' => administradorParaCapturas()];
    }],
    'existencias' => ['existencias', fn () => ['url' => route('admin.inventario.existencias.index'), 'usuario' => administradorParaCapturas()]],
    'ajuste inventario' => ['ajuste-inventario', fn () => ['url' => route('admin.inventario.ajustes.create'), 'usuario' => administradorParaCapturas()]],
    'proveedores' => ['proveedores', function () {
        Proveedor::factory()->count(2)->create();

        return ['url' => route('admin.compras.proveedores.index'), 'usuario' => administradorParaCapturas()];
    }],
    'orden compra crear' => ['orden-compra-crear', fn () => ['url' => route('admin.compras.ordenes.create'), 'usuario' => administradorParaCapturas()]],
    // ── Tienda pública (datos de fábrica: hero, anuncios, producto, colección y página del CMS). ──
    'tienda inicio con anuncios' => ['tienda-inicio-anuncios', function () {
        tiendaDePrueba(anuncios: 2);

        return ['url' => route('home'), 'usuario' => null];
    }],
    'tienda catalogo' => ['tienda-catalogo', function () {
        tiendaDePrueba();

        return ['url' => route('tienda.catalogo'), 'usuario' => null];
    }],
    'tienda catalogo vacio' => ['tienda-catalogo-vacio', fn () => ['url' => route('tienda.catalogo'), 'usuario' => null]],
    'tienda busqueda' => ['tienda-busqueda', function () {
        tiendaDePrueba();

        return ['url' => route('tienda.buscar', ['q' => 'prueba']), 'usuario' => null];
    }],
    'tienda busqueda sin resultados' => ['tienda-busqueda-sin-resultados', fn () => ['url' => route('tienda.buscar', ['q' => 'sin-coincidencias']), 'usuario' => null]],
    'tienda colecciones' => ['tienda-colecciones', function () {
        tiendaDePrueba();

        return ['url' => route('tienda.colecciones.index'), 'usuario' => null];
    }],
    'tienda coleccion' => ['tienda-coleccion', function () {
        $tienda = tiendaDePrueba();

        return ['url' => route('tienda.colecciones.show', $tienda['coleccion']->slug), 'usuario' => null];
    }],
    'tienda producto' => ['tienda-producto', function () {
        $tienda = tiendaDePrueba();

        return ['url' => route('tienda.productos.show', $tienda['producto']->slug), 'usuario' => null];
    }],
    'tienda pagina cms' => ['tienda-pagina-cms', function () {
        $tienda = tiendaDePrueba();

        return ['url' => route('tienda.paginas.show', $tienda['pagina']->slug), 'usuario' => null];
    }],
    'tienda carrito vacio' => ['tienda-carrito-vacio', fn () => ['url' => route('tienda.carrito.index'), 'usuario' => null]],
    'error 404' => ['error-404', fn () => ['url' => url('/direccion-inexistente'), 'usuario' => null]],
    'error 403' => ['error-403', fn () => ['url' => route('admin.panel'), 'usuario' => clienteParaCapturas()]],
    'mantenimiento 503' => ['mantenimiento-503', function () {
        app()->maintenanceMode()->activate([]);

        return ['url' => route('home'), 'usuario' => null, 'alTerminar' => fn () => app()->maintenanceMode()->deactivate()];
    }],
    // ── Portal del cliente (estados vacíos honestos). ──
    'cuenta pedidos' => ['cuenta-pedidos', fn () => ['url' => route('cuenta.pedidos.index'), 'usuario' => clienteParaCapturas()]],
    'cuenta pagos' => ['cuenta-pagos', fn () => ['url' => route('cuenta.pagos.index'), 'usuario' => clienteParaCapturas()]],
    'cuenta direcciones' => ['cuenta-direcciones', fn () => ['url' => route('cuenta.direcciones.index'), 'usuario' => clienteParaCapturas()]],
    'cuenta cotizaciones' => ['cuenta-cotizaciones', fn () => ['url' => route('cuenta.cotizaciones.index'), 'usuario' => clienteParaCapturas()]],
    'cuenta devoluciones' => ['cuenta-devoluciones', fn () => ['url' => route('cuenta.devoluciones.index'), 'usuario' => clienteParaCapturas()]],
    'cuenta devolucion crear' => ['cuenta-devolucion-crear', fn () => ['url' => route('cuenta.devoluciones.create'), 'usuario' => clienteParaCapturas()]],
    'cuenta garantias' => ['cuenta-garantias', fn () => ['url' => route('cuenta.garantias.index'), 'usuario' => clienteParaCapturas()]],
    'cuenta perfil' => ['cuenta-perfil', fn () => ['url' => route('profile.edit'), 'usuario' => clienteParaCapturas()]],
    'cuenta seguridad' => ['cuenta-seguridad', fn () => ['url' => route('security.edit'), 'usuario' => clienteParaCapturas()]],
]);

// Rutas GET del ERP sin parámetros que renderizan una página Inertia (se excluyen exportaciones y endpoints JSON,
// p. ej. `admin.punto-venta.clientes`, la búsqueda de clientes del mostrador).
dataset('paginas_erp', [
    'admin.catalogo.atributos.index',
    'admin.catalogo.colecciones.create',
    'admin.catalogo.colecciones.index',
    'admin.comercial.clientes.create',
    'admin.comercial.clientes.index',
    'admin.comercial.cotizaciones.create',
    'admin.comercial.cotizaciones.index',
    'admin.comercial.notas-credito.index',
    'admin.comercial.pedidos.create',
    'admin.comercial.pedidos.index',
    'admin.comercial.ventas.index',
    'admin.compras.cotizaciones.create',
    'admin.compras.cotizaciones.index',
    'admin.compras.ordenes.index',
    'admin.compras.proveedores.create',
    'admin.compras.recepciones.index',
    'admin.compras.solicitudes.create',
    'admin.compras.solicitudes.index',
    'admin.configuracion.categorias.index',
    'admin.contenido.banners.index',
    'admin.contenido.escenas.index',
    'admin.contenido.lineas.index',
    'admin.contenido.medios.index',
    'admin.contenido.paginas.index',
    'admin.contenido.preguntas.index',
    'admin.finanzas.cuentas.create',
    'admin.finanzas.cuentas.index',
    'admin.finanzas.documentos.index',
    'admin.finanzas.financiamiento.index',
    'admin.finanzas.gastos.create',
    'admin.finanzas.pagos.index',
    'admin.finanzas.periodos.index',
    'admin.finanzas.reportes.flujo',
    'admin.finanzas.reportes.resultados',
    'admin.finanzas.tablero',
    'admin.finanzas.transferencias.index',
    'admin.inventario.almacenes.index',
    'admin.inventario.conteos.index',
    'admin.inventario.lotes.index',
    'admin.inventario.materiales.create',
    'admin.inventario.movimientos.index',
    'admin.inventario.transferencias.create',
    'admin.maquinaria.alertas.index',
    'admin.maquinaria.mantenimientos.index',
    'admin.maquinaria.maquinas.create',
    'admin.maquinaria.maquinas.index',
    'admin.maquinaria.tipos.index',
    'admin.notificaciones.preferencias',
    'admin.personal.asistencia.index',
    'admin.personal.ausencias.index',
    'admin.personal.catalogos.index',
    'admin.personal.empleados.create',
    'admin.personal.empleados.index',
    'admin.posventa.devoluciones.create',
    'admin.posventa.devoluciones.index',
    'admin.posventa.garantias.create',
    'admin.posventa.garantias.index',
    'admin.posventa.politicas.edit',
    'admin.produccion.costeo.index',
    'admin.produccion.ordenes.create',
    'admin.produccion.ordenes.index',
    'admin.produccion.recetas.create',
    'admin.produccion.recetas.index',
    'admin.produccion.tablero',
    'admin.produccion.taller',
    'admin.produccion.tarifas.index',
    'admin.punto-venta.cajas.index',
    'admin.punto-venta.mostrador',
    'admin.punto-venta.promociones.create',
    'admin.punto-venta.promociones.index',
    'admin.punto-venta.reporte',
    'admin.punto-venta.sesiones.index',
    'admin.tienda.carritos.index',
    'admin.tienda.envios.index',
    'admin.tienda.eventos.index',
    'admin.tienda.intentos.index',
    'admin.tienda.metodos-envio.create',
    'admin.tienda.metodos-envio.index',
    'admin.tienda.pasarela.edit',
]);
