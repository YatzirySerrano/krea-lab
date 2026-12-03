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

/*
| Capturas de pantalla para revisión visual EXTERNA (una persona las revisa; los agentes no interpretan imágenes).
|
| Excluidas de la corrida normal. Ejecutar:  vendor/bin/pest tests/Browser/CapturasTest.php --group=capturas
| Una sola página:                           ... --group=capturas --filter='usuario detalle'
|
| Salida: storage/capturas/<YYYY-MM-DD>/<pagina>__<ancho>x<alto>__<tema>.png + INDICE.md (carpeta ignorada por git).
| Para agregar o quitar páginas, edita solo el dataset `paginas` al final del archivo.
*/

pest()->group('capturas');

const RESOLUCIONES_CAPTURA = [[390, 844], [768, 1024], [1440, 900], [1920, 1080]];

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

function clienteParaCapturas(): User
{
    $cliente = User::factory()->create(['name' => 'Cliente de prueba', 'email' => 'cliente@example.test']);
    $cliente->assignRole(CatalogoPermisos::ROL_CLIENTE);

    return $cliente;
}

/**
 * Registra en el índice las capturas de una página y regenera INDICE.md (re-ejecutar una página la reemplaza).
 *
 * @param  list<array{archivo: string, pagina: string, url: string, resolucion: string, tema: string}>  $filas
 */
function registrarEnIndice(string $pagina, array $filas): void
{
    $carpeta = carpetaCapturas();
    $rutaJson = $carpeta.'/.indice.json';

    /** @var array<string, list<array{archivo: string, pagina: string, url: string, resolucion: string, tema: string}>> $indice */
    $indice = File::exists($rutaJson) ? json_decode(File::get($rutaJson), true) : [];
    $indice[$pagina] = $filas;
    ksort($indice);
    File::put($rutaJson, json_encode($indice, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    $lineas = [
        '# Capturas '.basename($carpeta),
        '',
        'Generadas por `tests/Browser/CapturasTest.php` (Chromium headless, Playwright) para revisión visual externa.',
        'Las URLs corresponden al servidor de pruebas efímero; los datos son de fábrica (base en memoria).',
        '',
        '| Archivo | Página | URL | Resolución | Tema |',
        '| --- | --- | --- | --- | --- |',
    ];

    foreach ($indice as $filasPagina) {
        foreach ($filasPagina as $fila) {
            $lineas[] = "| `{$fila['archivo']}` | {$fila['pagina']} | `{$fila['url']}` | {$fila['resolucion']} | {$fila['tema']} |";
        }
    }

    File::put($carpeta.'/INDICE.md', implode("\n", $lineas)."\n");
}

test('captura', function (string $pagina, Closure $preparar) {
    /** @var array{url: string, usuario: User|null} $escenario */
    $escenario = $preparar();

    if ($escenario['usuario'] !== null) {
        $this->actingAs($escenario['usuario']);
    }

    $carpeta = carpetaCapturas();
    File::ensureDirectoryExists($carpeta);

    $ruta = parse_url($escenario['url'], PHP_URL_PATH) ?: '/';
    $filas = [];

    foreach (TEMAS_CAPTURA as $tema => $valorCookie) {
        // La cookie la lee el servidor (clase `dark` en <html>) y el esquema de color, el script del cliente.
        $this->withUnencryptedCookie('appearance', $valorCookie);

        $navegador = visit($escenario['url']);
        $navegador = $valorCookie === 'dark' ? $navegador->inDarkMode() : $navegador->inLightMode();

        $navegador->assertPathIs($ruta)
            ->assertScript('document.querySelector("#app")?.children.length > 0')
            ->assertScript('document.documentElement.classList.contains("dark")', $valorCookie === 'dark')
            ->assertNoJavaScriptErrors();

        foreach (RESOLUCIONES_CAPTURA as [$ancho, $alto]) {
            $archivo = "{$pagina}__{$ancho}x{$alto}__{$tema}.png";
            $temporal = 'captura-temporal__'.str_replace('.png', '', $archivo);

            $navegador->resize($ancho, $alto)->wait(0.3)->screenshot(fullPage: true, filename: $temporal);

            expect(File::move(base_path("tests/Browser/Screenshots/{$temporal}.png"), "{$carpeta}/{$archivo}"))->toBeTrue();

            $filas[] = [
                'archivo' => $archivo,
                'pagina' => $pagina,
                'url' => $ruta,
                'resolucion' => "{$ancho}x{$alto}",
                'tema' => $tema,
            ];
        }
    }

    registrarEnIndice($pagina, $filas);

    expect($filas)->toHaveCount(count(RESOLUCIONES_CAPTURA) * count(TEMAS_CAPTURA));
})->with('paginas');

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
]);
