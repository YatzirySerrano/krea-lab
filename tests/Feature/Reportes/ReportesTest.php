<?php

use App\Actions\Comercial\RegistrarVentaContado;
use App\Enums\EstadoMaquina;
use App\Enums\MetodoPago;
use App\Enums\TipoProducto;
use App\Jobs\GenerarExportacion;
use App\Models\CompensacionEmpleado;
use App\Models\ComponentePaquete;
use App\Models\Empleado;
use App\Models\Maquina;
use App\Models\Producto;
use App\Models\RegistroAsistencia;
use App\Models\RegistroAuditoria;
use App\Models\Rol;
use App\Models\User;
use App\Models\VarianteProducto;
use App\Notifications\ExportacionLista;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Configuracion\ServicioConfiguracion;
use App\Services\Finanzas\IndicadoresFinancieros;
use App\Services\Finanzas\RangoComercial;
use App\Services\Reportes\CatalogoReportes;
use App\Services\Reportes\EjecutorReporte;
use App\Services\Reportes\FiltrosReporte;
use App\Support\Exportacion\EscritorCsv;
use App\Support\Exportacion\Exportador;
use App\Support\Permisos\CatalogoPermisos;
use Carbon\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Finanzas\MundoFinanciero;

if (! function_exists('usuarioReportesCon')) {
    /**
     * @param  list<string>  $permisos
     */
    function usuarioReportesCon(array $permisos): User
    {
        $nombre = 'prueba_'.Str::lower(Str::random(8));
        Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
            ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

        return User::factory()->conRol($nombre)->create();
    }

    /**
     * Fuerza la ruta en cola (límite inmediato 0) sin generar miles de registros.
     */
    function exportarSiempreEnCola(): void
    {
        app()->bind(Exportador::class, fn ($app) => new Exportador(
            $app->make(EjecutorReporte::class), $app->make(RegistradorAuditoria::class), $app->make(ServicioConfiguracion::class), limiteInmediato: 0,
        ));
    }

    /**
     * Ruta del archivo de una descarga (BinaryFileResponse), sin enviarlo.
     */
    function archivoDescargado(TestResponse $respuesta): string
    {
        return $respuesta->baseResponse->getFile()->getPathname();
    }

    /**
     * @return array{hoja: SimpleXMLElement, metadatos: SimpleXMLElement, zip: ZipArchive}
     */
    function abrirXlsx(string $ruta): array
    {
        $zip = new ZipArchive;
        expect($zip->open($ruta))->toBeTrue();

        foreach (['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml'] as $parte) {
            expect(simplexml_load_string((string) $zip->getFromName($parte)))->not->toBeFalse("{$parte} debe ser XML válido");
        }

        $hoja = simplexml_load_string((string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $metadatos = simplexml_load_string((string) $zip->getFromName('xl/worksheets/sheet2.xml'));
        expect($hoja)->not->toBeFalse()->and($metadatos)->not->toBeFalse();

        return ['hoja' => $hoja, 'metadatos' => $metadatos, 'zip' => $zip];
    }

    /**
     * Filas de una hoja como listas de [valor, tipo, estilo].
     *
     * @return list<list<array{0: string, 1: string, 2: string}>>
     */
    function celdasXlsx(SimpleXMLElement $hoja): array
    {
        $filas = [];

        foreach ($hoja->sheetData->row as $fila) {
            $celdas = [];

            foreach ($fila->c as $celda) {
                $tipo = (string) $celda['t'];
                $valor = $tipo === 'inlineStr' ? (string) $celda->is->t : (string) $celda->v;
                $celdas[] = [$valor, $tipo, (string) $celda['s']];
            }

            $filas[] = $celdas;
        }

        return $filas;
    }
}

beforeEach(function () {
    Storage::fake('local');
    $this->mundo = MundoFinanciero::crear();
    $this->consulta = ['desde' => '2026-12-01', 'hasta' => '2026-12-15'];
    $this->rango = RangoComercial::dias('2026-12-01', '2026-12-15');

    // Dos pedidos entregados (P1 cobrado completo antes de entregar, P2 con anticipo) y un anticipo sin entregar.
    $p1 = $this->mundo->pedido();
    $this->mundo->cobrar($p1, 116000, $this->mundo->banco, MetodoPago::Transferencia, 'cobro-1');
    $this->mundo->entregar($p1, 'entrega-1');
    $p2 = $this->mundo->pedido('2');
    $this->mundo->cobrar($p2, 50000, $this->mundo->caja, MetodoPago::Efectivo, 'cobro-2');
    $this->mundo->entregar($p2, 'entrega-2');
    $this->mundo->cobrar($this->mundo->pedido(), 30000, $this->mundo->caja, MetodoPago::Efectivo, 'anticipo-3');
});

afterEach(fn () => Carbon::setTestNow());

test('dashboard, reports and IndicadoresFinancieros agree on the same known world', function () {
    $indicadores = app(IndicadoresFinancieros::class);
    $ejecutor = app(EjecutorReporte::class);
    $catalogo = app(CatalogoReportes::class);
    $gerente = usuarioReportesCon([
        'reportes.ventas.consultar', 'reportes.inventario.consultar', 'finanzas.reportes.consultar',
        'inventario.existencias.consultar', 'inventario.costos.consultar', 'comercial.margenes.consultar',
    ]);

    $ventasNetas = $indicadores->ventasNetas($this->rango);
    $cobros = $indicadores->cobros($this->rango);
    expect($ventasNetas)->toBe(300000)->and($cobros)->toBe(196000);

    $this->actingAs($gerente)->get(route('admin.panel', $this->consulta))
        ->assertInertia(fn (Assert $p) => $p
            ->component('admin/Panel')
            ->where('secciones.ventas', true)
            ->where('secciones.operacion', false)
            ->missing('ventas')
            ->loadDeferredProps(fn (Assert $r) => $r
                ->where('ventas.ventas_netas.actual', $ventasNetas)
                ->where('ventas.cobros.actual', $cobros)
                ->where('ventas.ventas_netas.anterior', 0)
                ->where('ventas.utilidad_bruta.actual', $indicadores->utilidadBruta($this->rango))
                ->where('ventas.margen_bruto_porcentaje', IndicadoresFinancieros::porcentaje($indicadores->margenBruto($this->rango)))
                ->where('finanzas.anticipos', $indicadores->anticipos())
                ->where('finanzas.cuentas_por_cobrar', $indicadores->cuentasPorCobrar())
                ->where('finanzas.flujo_neto.actual', $indicadores->flujoEfectivo($this->rango)['neto'])
                ->where('inventario.valor_centavos', $indicadores->inventario())
                ->where('operacion', null)));

    $filtros = fn (string $clave, array $extra = []) => FiltrosReporte::validar($catalogo->buscar($clave), [...$this->consulta, ...$extra]);

    expect($ejecutor->totales($catalogo->buscar('ventas-por-canal'), $filtros('ventas-por-canal'), $gerente))
        ->toMatchArray(['ventas_netas_centavos' => $ventasNetas, 'importe_bruto_centavos' => $indicadores->ventasBrutas($this->rango), 'ventas' => 2])
        ->and($ejecutor->totales($catalogo->buscar('cobros-por-metodo'), $filtros('cobros-por-metodo'), $gerente)['neto_centavos'])->toBe($cobros)
        ->and($ejecutor->totales($catalogo->buscar('ventas-por-producto'), $filtros('ventas-por-producto'), $gerente)['subtotal_centavos'])
        ->toBe($indicadores->ventasBrutas($this->rango) - $indicadores->descuentos($this->rango))
        ->and($ejecutor->totales($catalogo->buscar('inventario-existencias'), $filtros('inventario-existencias'), $gerente)['valor_centavos'])
        ->toBe($indicadores->inventario() - $indicadores->produccionEnProceso());

    // La pantalla del reporte entrega los mismos totales (prop diferida).
    $this->get(route('admin.reportes.show', ['reporte' => 'ventas-por-canal', ...$this->consulta]))
        ->assertInertia(fn (Assert $p) => $p
            ->component('admin/reportes/Reporte')
            ->loadDeferredProps(fn (Assert $r) => $r
                ->where('resultado.totales.ventas_netas_centavos', $ventasNetas)
                ->where('resultado.filas.total', 1)
                ->where('resultado.filas.data.0.canal', 'Tienda en línea')));
});

test('the sales report costs a package line as the sum of its components and agrees with the cost of sales', function () {
    $paquete = Producto::factory()->create(['tipo' => TipoProducto::Paquete, 'impuesto_id' => $this->mundo->iva->id, 'precio_incluye_impuestos' => true]);
    $variantePaquete = VarianteProducto::factory()->create(['producto_id' => $paquete->id, 'precio_centavos' => 232000]);
    ComponentePaquete::query()->forceCreate(['producto_id' => $paquete->id, 'variante_producto_id' => $this->mundo->variante->id, 'cantidad' => '2', 'orden' => 0]);
    app(RegistrarVentaContado::class)->ejecutar([['variante' => $variantePaquete, 'cantidad' => '1']], $this->mundo->caja, MetodoPago::Efectivo, $this->mundo->usuario, 'ticket-paquete');

    $gerente = usuarioReportesCon(['reportes.ventas.consultar', 'comercial.costos.consultar', 'comercial.margenes.consultar']);
    $catalogo = app(CatalogoReportes::class);
    $reporte = $catalogo->buscar('ventas-por-producto');
    $totales = app(EjecutorReporte::class)->totales($reporte, FiltrosReporte::validar($reporte, $this->consulta), $gerente);

    // Tres lámparas sueltas y dos dentro del paquete, a $400.00 de costo promedio cada una.
    expect($totales['costo_centavos'])->toBe(app(IndicadoresFinancieros::class)->costoVentas($this->rango))
        ->and($totales['costo_centavos'])->toBe(5 * 40000)
        ->and((int) $totales['lineas_sin_costo'])->toBe(0);
});

test('margins and costs only appear with their permissions, on screen and inside the exported file', function () {
    $sinCostos = usuarioReportesCon(['reportes.ventas.consultar', 'reportes.exportar']);
    $conCostos = usuarioReportesCon(['reportes.ventas.consultar', 'reportes.exportar', 'comercial.costos.consultar', 'comercial.margenes.consultar']);
    $consulta = ['reporte' => 'ventas-por-producto', ...$this->consulta];

    $this->actingAs($sinCostos)->get(route('admin.reportes.show', $consulta))
        ->assertInertia(fn (Assert $p) => $p
            ->where('columnas', fn ($columnas) => collect($columnas)->pluck('clave')->intersect(['costo_centavos', 'utilidad_centavos', 'margen'])->isEmpty())
            ->where('columnasOmitidas', ['Costo de lo vendido', 'Líneas sin costo', 'Utilidad bruta', 'Margen %'])
            ->loadDeferredProps(fn (Assert $r) => $r->missing('resultado.filas.data.0.costo_centavos')->missing('resultado.totales.margen')));

    $xlsx = abrirXlsx(archivoDescargado($this->get(route('admin.reportes.exportar', [...$consulta, 'formato' => 'xlsx']))->assertOk()));
    $encabezados = array_column(celdasXlsx($xlsx['hoja'])[0], 0);
    expect($encabezados)->not->toContain('Costo de lo vendido')->not->toContain('Margen %')->not->toContain('Utilidad bruta')
        ->and((string) $xlsx['zip']->getFromName('xl/worksheets/sheet1.xml'))->not->toContain('400.00');

    $csv = file_get_contents(archivoDescargado($this->get(route('admin.reportes.exportar', [...$consulta, 'formato' => 'csv']))->assertOk()));
    expect($csv)->not->toContain('Costo')->not->toContain('Margen');

    $this->actingAs($conCostos);
    $filas = celdasXlsx(abrirXlsx(archivoDescargado($this->get(route('admin.reportes.exportar', [...$consulta, 'formato' => 'xlsx']))))['hoja']);
    $encabezados = array_column($filas[0], 0);
    $lampara = array_combine($encabezados, array_column($filas[1], 0));
    expect($encabezados)->toContain('Costo de lo vendido')->toContain('Margen %')
        ->and($lampara)->toMatchArray(['Cantidad' => '3', 'Venta sin impuestos' => '3000.00', 'Costo de lo vendido' => '1200.00', 'Utilidad bruta' => '1800.00', 'Margen %' => '60.00']);
});

test('the XLSX file is a valid workbook with numeric cells, totals and a metadata sheet', function () {
    $usuario = usuarioReportesCon(['reportes.ventas.consultar', 'reportes.exportar']);

    $respuesta = $this->actingAs($usuario)->get(route('admin.reportes.exportar', ['reporte' => 'ventas-por-canal', 'formato' => 'xlsx', ...$this->consulta]))
        ->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    expect($respuesta->headers->get('Content-Disposition'))->toContain('ventas-por-canal-2026-12-15-');

    $xlsx = abrirXlsx(archivoDescargado($respuesta));
    $filas = celdasXlsx($xlsx['hoja']);

    expect($filas)->toHaveCount(3)
        ->and($filas[0][0])->toBe(['Canal', 'inlineStr', '1'])
        ->and($filas[1][0])->toBe(['Tienda en línea', 'inlineStr', '0'])
        ->and($filas[1][1])->toBe(['2', '', '5'])
        ->and($filas[1][5])->toBe(['3000.00', '', '2'])
        ->and($filas[1][6])->toBe(['480.00', '', '2'])
        ->and($filas[2][0])->toBe(['Total', 'inlineStr', '6'])
        ->and($filas[2][5])->toBe(['3000.00', '', '7'])
        ->and((string) $xlsx['hoja']->cols->col[0]['width'])->toBe('24')
        ->and((string) $xlsx['hoja']->sheetViews->sheetView->pane['state'])->toBe('frozen');

    $metadatos = collect(celdasXlsx($xlsx['metadatos']))->mapWithKeys(fn (array $f) => [$f[0][0] => $f[1][0]]);
    expect($metadatos['Reporte'])->toBe('Ventas por canal')
        ->and($metadatos['Filtro: Periodo'])->toBe('01/12/2026 al 15/12/2026')
        ->and($metadatos['Generado'])->toBe('15/12/2026 14:00 (America/Mexico_City)')
        ->and($metadatos['Generado por'])->toBe($usuario->name)
        ->and($metadatos['Filas'])->toBe('1')
        ->and($metadatos['Leyenda'])->toContain('No es un comprobante fiscal');
});

test('the CSV export is UTF-8 with BOM, comma separated, pesos with two decimals and a total row', function () {
    $usuario = usuarioReportesCon(['reportes.ventas.consultar', 'reportes.exportar']);

    $respuesta = $this->actingAs($usuario)->get(route('admin.reportes.exportar', ['reporte' => 'cobros-por-metodo', 'formato' => 'csv', ...$this->consulta]))
        ->assertOk();
    $contenido = (string) file_get_contents(archivoDescargado($respuesta));

    expect(str_starts_with($contenido, EscritorCsv::BOM))->toBeTrue()
        ->and(explode("\r\n", trim(substr($contenido, 3))))->toBe([
            '"Método de pago",Movimientos,Cobrado,Reembolsado,Neto',
            'Efectivo,2,800.00,0.00,800.00',
            'Transferencia,1,1160.00,0.00,1160.00',
            'Total,3,1960.00,0.00,1960.00',
        ]);
});

test('exports are audited without their data and require the export permission', function () {
    $consultor = usuarioReportesCon(['reportes.ventas.consultar']);
    $exportador = usuarioReportesCon(['reportes.ventas.consultar', 'reportes.exportar']);
    $consulta = ['reporte' => 'ventas-por-cliente', 'formato' => 'csv', ...$this->consulta];

    $this->actingAs($consultor)->get(route('admin.reportes.exportar', $consulta))->assertForbidden();
    $this->get(route('admin.reportes.imprimir', $consulta))->assertForbidden();

    $this->actingAs($exportador)->get(route('admin.reportes.exportar', $consulta))->assertOk();
    $this->get(route('admin.reportes.imprimir', $consulta))->assertInertia(fn (Assert $p) => $p
        ->component('admin/reportes/Imprimir')
        ->has('filas', 1)
        ->where('reporte.leyenda', fn (string $l) => str_contains($l, 'No es un comprobante fiscal'))
        ->where('columnasOmitidas', ['Correo', 'Teléfono']));

    $registros = RegistroAuditoria::query()->where('accion', 'exportar')->orderBy('id')->get();
    expect($registros)->toHaveCount(2)
        ->and($registros[0]->usuario_id)->toBe($exportador->id)
        ->and($registros[0]->contexto)->toMatchArray(['reporte' => 'ventas-por-cliente', 'formato' => 'csv', 'modo' => 'inmediata', 'filas' => 1, 'columnas_omitidas' => ['correo', 'telefono']])
        ->and($registros[1]->contexto)->toMatchArray(['formato' => 'pdf', 'modo' => 'impresion'])
        ->and($registros[0]->valores_nuevos)->toBeNull()
        ->and(json_encode($registros->toArray()))->not->toContain($this->mundo->cliente->nombre);
});

test('reports are authorized per permission and unknown reports are not found', function () {
    $sinReportes = usuarioReportesCon([]);
    $inventario = usuarioReportesCon(['reportes.inventario.consultar']);

    $this->actingAs($sinReportes)->get(route('admin.reportes.index'))->assertForbidden();
    $this->get(route('admin.reportes.show', 'ventas-por-canal'))->assertForbidden();
    $this->get(route('admin.panel'))->assertInertia(fn (Assert $p) => $p
        ->where('secciones', ['ventas' => false, 'margen' => false, 'finanzas' => false, 'inventario' => false, 'valor_inventario' => false, 'operacion' => false])
        ->loadDeferredProps(fn (Assert $r) => $r->where('ventas', null)->where('finanzas', null)->where('inventario', null)->where('operacion', null)));

    $this->actingAs($inventario)->get(route('admin.reportes.index'))
        ->assertInertia(fn (Assert $p) => $p->where('reportes', fn ($r) => collect($r)->pluck('grupo')->unique()->values()->all() === ['Inventario'])->where('enlaces', []));
    $this->get(route('admin.reportes.show', 'ventas-por-canal'))->assertForbidden();
    $this->get(route('admin.reportes.show', 'no-existe'))->assertNotFound();
    $this->get(route('admin.reportes.show', 'inventario-existencias'))
        ->assertInertia(fn (Assert $p) => $p->loadDeferredProps(fn (Assert $r) => $r->missing('resultado.totales.valor_centavos')->missing('resultado.filas.data.0.valor_centavos')));
});

test('large exports are queued with the same filters and audited at request time', function () {
    exportarSiempreEnCola();
    $duenio = usuarioReportesCon(['reportes.inventario.consultar', 'reportes.exportar']);
    Queue::fake();

    $this->actingAs($duenio)->get(route('admin.reportes.exportar', ['reporte' => 'inventario-kardex', 'formato' => 'xlsx', 'desde' => '2025-01-01', 'hasta' => '2026-12-15']))
        ->assertRedirect(route('admin.reportes.exportaciones.index'));

    Queue::assertPushed(GenerarExportacion::class, fn (GenerarExportacion $job) => $job->usuarioId === $duenio->id
        && $job->reporte === 'inventario-kardex' && $job->formato === 'xlsx' && $job->filtros === ['desde' => '2025-01-01', 'hasta' => '2026-12-15']);
    expect(RegistroAuditoria::query()->where('accion', 'exportar')->sole()->contexto)->toMatchArray(['modo' => 'en_cola', 'formato' => 'xlsx']);
    $this->get(route('admin.reportes.exportaciones.index'))
        ->assertInertia(fn (Assert $p) => $p->has('exportaciones', 1)->where('exportaciones.0.estado', 'pendiente')->where('exportaciones.0.descarga', null));
});

test('a queued export notifies its owner with a signed, temporary link that nobody else can use', function () {
    exportarSiempreEnCola();
    Notification::fake();
    $duenio = usuarioReportesCon(['reportes.inventario.consultar', 'reportes.exportar']);
    $otro = usuarioReportesCon(['reportes.inventario.consultar', 'reportes.exportar']);

    $this->actingAs($duenio)->get(route('admin.reportes.exportar', ['reporte' => 'inventario-kardex', 'formato' => 'xlsx', 'desde' => '2025-01-01', 'hasta' => '2026-12-15']))
        ->assertRedirect();

    $enlace = '';
    Notification::assertSentTo($duenio, ExportacionLista::class, function (ExportacionLista $n) use (&$enlace, $duenio): bool {
        $enlace = $n->enlace;

        return $n->toArray($duenio)['tipo'] === 'exportacion_lista' && $n->ficha['estado'] === 'lista' && $n->ficha['filas'] > 0;
    });

    $encabezados = array_column(celdasXlsx(abrirXlsx(archivoDescargado($this->get($enlace)->assertOk()))['hoja'])[0], 0);
    expect($encabezados)->toContain('Movimiento')->not->toContain('Costo');

    $this->get((string) strtok($enlace, '?'))->assertForbidden();
    $this->actingAs($otro)->get($enlace)->assertNotFound();
    $this->get(URL::temporarySignedRoute('admin.reportes.exportaciones.descargar', now()->addHour(), ['exportacion' => (string) Str::uuid()]))->assertNotFound();

    Carbon::setTestNow(now()->addHours(25));
    $this->actingAs($duenio)->get($enlace)->assertForbidden();
    $this->artisan('krea:depurar-exportaciones')->assertSuccessful();
    expect(Storage::disk('local')->allFiles('exportaciones'))->toBe([]);
});

test('a queued file with cost columns is not handed over once the owner loses the cost permission', function () {
    exportarSiempreEnCola();
    Notification::fake();
    $duenio = usuarioReportesCon(['reportes.inventario.consultar', 'reportes.exportar', 'inventario.costos.consultar']);

    $this->actingAs($duenio)->get(route('admin.reportes.exportar', ['reporte' => 'inventario-kardex', 'formato' => 'csv', 'desde' => '2025-01-01', 'hasta' => '2026-12-15']))
        ->assertRedirect();

    $enlace = '';
    Notification::assertSentTo($duenio, ExportacionLista::class, function (ExportacionLista $n) use (&$enlace): bool {
        $enlace = $n->enlace;

        return in_array('costo_total_centavos', $n->ficha['columnas'], true);
    });

    $this->get($enlace)->assertOk();

    $duenio->roles()->sole()->revokePermissionTo('inventario.costos.consultar');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($duenio->fresh())->get($enlace)->assertForbidden();
});

test('every catalog report renders, totals and exports for a user with every permission', function (string $clave) {
    $this->actingAs($this->mundo->usuario);
    $consulta = ['reporte' => $clave, 'desde' => '2025-01-01', 'hasta' => '2026-12-15'];

    $this->get(route('admin.reportes.show', $consulta))
        ->assertInertia(fn (Assert $p) => $p->component('admin/reportes/Reporte')->where('columnasOmitidas', [])
            ->loadDeferredProps(fn (Assert $r) => $r->has('resultado.filas.data')));

    abrirXlsx(archivoDescargado($this->get(route('admin.reportes.exportar', [...$consulta, 'formato' => 'xlsx']))->assertOk()));
    $this->get(route('admin.reportes.imprimir', $consulta))->assertOk();
})->with([
    'ventas-por-canal', 'ventas-por-producto', 'ventas-por-categoria', 'ventas-por-cliente', 'ventas-por-vendedor', 'cobros-por-metodo',
    'cobranza-antiguedad', 'cuentas-por-pagar-antiguedad', 'compras-por-proveedor', 'inventario-existencias', 'inventario-kardex',
    'inventario-rotacion', 'inventario-lotes', 'produccion-por-estado', 'produccion-ordenes', 'produccion-uso-maquinas',
    'posventa-devoluciones', 'posventa-garantias', 'personal-asistencia', 'personal-ausencias',
]);

test('operational counts on the dashboard match the reports and salaries need their own permission', function () {
    Maquina::factory()->enEstado(EstadoMaquina::EnMantenimiento)->create();
    Maquina::factory()->create();
    $empleado = Empleado::factory()->create();
    RegistroAsistencia::query()->create(['empleado_id' => $empleado->id, 'fecha' => '2026-12-10', 'entrada_en' => '2026-12-10 15:00:00', 'salida_en' => '2026-12-10 23:30:00', 'origen' => 'manual']);
    RegistroAsistencia::query()->create(['empleado_id' => $empleado->id, 'fecha' => '2026-12-11', 'entrada_en' => '2026-12-11 15:00:00', 'origen' => 'manual']);
    CompensacionEmpleado::query()->create(['empleado_id' => $empleado->id, 'sueldo_base_centavos' => 1_234_500, 'periodicidad' => 'quincenal', 'vigente_desde' => '2026-01-15']);

    $supervisor = usuarioReportesCon(['maquinaria.maquinas.consultar', 'comercial.pedidos.consultar', 'reportes.personal.consultar', 'reportes.exportar']);
    $this->actingAs($supervisor)->get(route('admin.panel', $this->consulta))
        ->assertInertia(fn (Assert $p) => $p->where('secciones.operacion', true)->loadDeferredProps(fn (Assert $r) => $r
            ->where('operacion.maquinas', ['en_mantenimiento' => 1, 'fuera_de_servicio' => 0])
            ->where('operacion.pedidos.por_entregar', 1)
            ->where('operacion.pedidos.del_periodo.1', ['estado' => 'confirmado', 'etiqueta' => 'Confirmado', 'total' => 1])
            ->missing('operacion.produccion')
            ->where('ventas', null)));

    $consulta = ['reporte' => 'personal-asistencia', ...$this->consulta];
    $this->get(route('admin.reportes.show', $consulta))->assertInertia(fn (Assert $p) => $p
        ->where('columnasOmitidas', ['Sueldo base vigente', 'Periodicidad'])
        ->loadDeferredProps(fn (Assert $r) => $r
            ->where('resultado.filas.data.0', fn ($fila) => $fila['dias_asistencia'] === 2 && $fila['registros_abiertos'] === 1 && $fila['horas'] === '8.5'
                && ! array_key_exists('sueldo_base_centavos', $fila->toArray()))));
    expect((string) file_get_contents(archivoDescargado($this->get(route('admin.reportes.exportar', [...$consulta, 'formato' => 'csv'])))))
        ->not->toContain('12345.00')->not->toContain('Sueldo');

    $this->actingAs($this->mundo->usuario);
    expect((string) file_get_contents(archivoDescargado($this->get(route('admin.reportes.exportar', [...$consulta, 'formato' => 'csv'])))))
        ->toContain('12345.00')->toContain('Quincenal');
});

test('the dataset above covers the whole report catalog', function () {
    expect(array_map(fn ($r) => $r->clave(), app(CatalogoReportes::class)->todos()))->toHaveCount(20);
});
