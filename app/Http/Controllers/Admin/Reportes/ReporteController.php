<?php

namespace App\Http\Controllers\Admin\Reportes;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Configuracion\ServicioConfiguracion;
use App\Services\Reportes\CatalogoReportes;
use App\Services\Reportes\Columna;
use App\Services\Reportes\EjecutorReporte;
use App\Services\Reportes\Filtro;
use App\Services\Reportes\FiltrosReporte;
use App\Services\Reportes\Reporte;
use App\Support\Exportacion\Exportador;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Índice, consulta y vista imprimible de los reportes. Cada reporte se autoriza con sus permisos; las columnas
 * sensibles se quitan en el servidor (`EjecutorReporte`) antes de llegar a la interfaz.
 */
class ReporteController extends Controller
{
    /** Filas máximas en la vista imprimible (PDF desde el navegador); para más, Excel o CSV. */
    public const int LIMITE_IMPRESION = 1000;

    public function __construct(
        private readonly CatalogoReportes $catalogo,
        private readonly EjecutorReporte $ejecutor,
    ) {}

    public function index(Request $request): Response
    {
        $usuario = $this->usuario($request);
        $reportes = $this->catalogo->disponiblesPara($usuario);
        $enlaces = $this->enlacesExistentes($usuario);

        abort_if($reportes === [] && $enlaces === [], 403);

        return Inertia::render('admin/reportes/Index', [
            'reportes' => array_map(fn (Reporte $r): array => [
                'clave' => $r->clave(),
                'titulo' => $r->titulo(),
                'descripcion' => $r->descripcion(),
                'grupo' => $r->grupo(),
                'href' => route('admin.reportes.show', $r->clave(), false),
            ], $reportes),
            'enlaces' => $enlaces,
            'puedeExportar' => $usuario->can('reportes.exportar'),
        ]);
    }

    public function show(Request $request, string $reporte): Response
    {
        $usuario = $this->usuario($request);
        $definicion = $this->autorizar($reporte, $usuario);
        $filtros = FiltrosReporte::validar($definicion, $request->query());
        $pagina = max(1, $request->integer('page', 1));

        return Inertia::render('admin/reportes/Reporte', [
            ...$this->encabezado($definicion, $filtros, $usuario),
            'puedeExportar' => $usuario->can('reportes.exportar'),
            'formatos' => Exportador::FORMATOS,
            'limites' => ['inmediato' => app(Exportador::class)->limiteInmediato, 'maximo' => app(Exportador::class)->limiteMaximo],
            'resultado' => Inertia::defer(function () use ($definicion, $filtros, $usuario, $pagina, $request): array {
                $paginador = $this->ejecutor->pagina($definicion, $filtros, $usuario, $pagina)
                    ->withPath($request->url())
                    ->appends(array_filter($request->query(), fn (mixed $v, string $k): bool => $k !== 'page' && is_string($v), ARRAY_FILTER_USE_BOTH));

                return [
                    'filas' => $paginador,
                    'totales' => $this->ejecutor->totales($definicion, $filtros, $usuario),
                ];
            }),
        ]);
    }

    /**
     * Vista imprimible (tamaño carta) con encabezado de la empresa. Es una exportación: exige `reportes.exportar`
     * y queda en la bitácora.
     */
    public function imprimir(Request $request, string $reporte, Exportador $exportador, ServicioConfiguracion $configuracion): Response
    {
        $usuario = $this->usuario($request);
        $definicion = $this->autorizar($reporte, $usuario);
        Gate::authorize('reportes.exportar');
        $filtros = FiltrosReporte::validar($definicion, $request->query());

        $filas = [];
        $this->ejecutor->recorrer($definicion, $filtros, $usuario, function (array $fila) use (&$filas): void {
            $filas[] = $fila;
        }, self::LIMITE_IMPRESION + 1);
        $truncado = count($filas) > self::LIMITE_IMPRESION;
        $filas = array_slice($filas, 0, self::LIMITE_IMPRESION);

        $exportador->auditar($definicion, $filtros, $usuario, 'pdf', 'impresion', count($filas));

        return Inertia::render('admin/reportes/Imprimir', [
            ...$this->encabezado($definicion, $filtros, $usuario),
            'filas' => $filas,
            'totales' => $this->ejecutor->totales($definicion, $filtros, $usuario),
            'truncado' => $truncado,
            'limite' => self::LIMITE_IMPRESION,
            'empresa' => array_intersect_key($configuracion->grupo('empresa'), array_flip(['nombre_comercial', 'razon_social', 'rfc', 'domicilio_fiscal', 'telefono', 'correo_contacto'])),
            'generado' => ['fecha' => Formato::fechaHora(CarbonImmutable::now()), 'usuario' => $usuario->name],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function encabezado(Reporte $reporte, FiltrosReporte $filtros, User $usuario): array
    {
        return [
            'reporte' => [
                'clave' => $reporte->clave(),
                'titulo' => $reporte->titulo(),
                'descripcion' => $reporte->descripcion(),
                'grupo' => $reporte->grupo(),
                'leyenda' => $reporte->leyenda(),
                'notas' => $reporte->notas(),
            ],
            'filtrosDisponibles' => array_map(fn (Filtro $f): array => $f->aArreglo(), $reporte->filtros()),
            'filtros' => (object) $filtros->aArreglo(),
            'descripcionFiltros' => $filtros->descripcion($reporte),
            'columnas' => array_map(fn (Columna $c): array => $c->aArreglo(), $this->ejecutor->columnas($reporte, $usuario)),
            'columnasOmitidas' => array_values(array_map(
                fn (Columna $c): string => $c->titulo,
                array_filter($reporte->columnas(), fn (Columna $c): bool => ! $c->visiblePara($usuario)),
            )),
        ];
    }

    private function autorizar(string $clave, User $usuario): Reporte
    {
        $reporte = $this->catalogo->buscar($clave);
        abort_if($reporte === null, 404);
        abort_unless($reporte->puedeConsultar($usuario), 403);

        return $reporte;
    }

    /**
     * Reportes que ya existen en otros módulos y se enlazan desde el índice (no se duplican).
     *
     * @return list<array{titulo: string, descripcion: string, grupo: string, href: string}>
     */
    private function enlacesExistentes(User $usuario): array
    {
        $enlaces = [];

        if ($usuario->can('finanzas.reportes.consultar')) {
            $enlaces[] = ['titulo' => 'Estado de resultados', 'descripcion' => 'Resultado gerencial del periodo: ventas netas, costo, gastos y utilidad.', 'grupo' => 'Finanzas', 'href' => route('admin.finanzas.reportes.resultados', [], false)];
            $enlaces[] = ['titulo' => 'Flujo de efectivo', 'descripcion' => 'Entradas y salidas de dinero por operación, inversión y financiamiento.', 'grupo' => 'Finanzas', 'href' => route('admin.finanzas.reportes.flujo', [], false)];
        }

        if ($usuario->can('punto_venta.cortes.consultar')) {
            $enlaces[] = ['titulo' => 'Ventas de mostrador', 'descripcion' => 'Tickets por sesión de caja, cajero y forma de pago.', 'grupo' => 'Ventas', 'href' => route('admin.punto-venta.reporte', [], false)];
        }

        return $enlaces;
    }

    private function usuario(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        return $usuario;
    }
}
