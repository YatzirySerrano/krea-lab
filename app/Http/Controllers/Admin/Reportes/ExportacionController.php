<?php

namespace App\Http\Controllers\Admin\Reportes;

use App\Http\Controllers\Controller;
use App\Jobs\GenerarExportacion;
use App\Models\User;
use App\Services\Reportes\CatalogoReportes;
use App\Services\Reportes\Columna;
use App\Services\Reportes\EjecutorReporte;
use App\Services\Reportes\FiltrosReporte;
use App\Support\Exportacion\ArchivosExportacion;
use App\Support\Exportacion\Exportador;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Exportaciones CSV/XLSX. Hasta `LIMITE_INMEDIATO` filas se descargan al momento; más se generan en cola y se avisa
 * con una notificación. Toda exportación exige el permiso del reporte y `reportes.exportar`, y queda auditada.
 */
class ExportacionController extends Controller
{
    public function __construct(
        private readonly CatalogoReportes $catalogo,
        private readonly Exportador $exportador,
        private readonly ArchivosExportacion $archivos,
    ) {}

    public function exportar(Request $request, string $reporte, EjecutorReporte $ejecutor): BinaryFileResponse|RedirectResponse
    {
        $usuario = $this->usuario($request);
        $definicion = $this->catalogo->buscar($reporte);
        abort_if($definicion === null, 404);
        abort_unless($definicion->puedeConsultar($usuario), 403);
        Gate::authorize('reportes.exportar');

        $formato = $request->validate(['formato' => ['required', Rule::in(array_keys(Exportador::FORMATOS))]])['formato'];
        $filtros = FiltrosReporte::validar($definicion, $request->query());
        $total = $ejecutor->contar($definicion, $filtros);

        if ($total > $this->exportador->limiteMaximo) {
            throw ValidationException::withMessages([
                'formato' => 'El reporte tiene '.number_format($total).' filas; el máximo por exportación es '.number_format($this->exportador->limiteMaximo).'. Acota los filtros.',
            ]);
        }

        if ($total <= $this->exportador->limiteInmediato) {
            $ruta = tempnam(sys_get_temp_dir(), 'krea-exportacion-');
            abort_if($ruta === false, 500);
            $filas = $this->exportador->generar($definicion, $filtros, $usuario, $formato, $ruta);
            $this->exportador->auditar($definicion, $filtros, $usuario, $formato, 'inmediata', $filas);
            $nombre = Str::slug($definicion->titulo()).'-'.CarbonImmutable::now()->setTimezone(Formato::zonaHoraria())->format('Y-m-d-His').'.'.$formato;

            return response()->download($ruta, $nombre, ['Content-Type' => $this->exportador->escritor($formato)->tipoMime()])->deleteFileAfterSend();
        }

        $ficha = $this->archivos->registrarPendiente($usuario, $definicion->clave(), $definicion->titulo(), $formato, $filtros->aArreglo());
        $this->exportador->auditar($definicion, $filtros, $usuario, $formato, 'en_cola', $total);
        GenerarExportacion::dispatch($usuario->id, (string) $ficha['uuid'], $definicion->clave(), $filtros->aArreglo(), $formato);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La exportación se está generando. Te avisaremos en notificaciones cuando esté lista.']);

        return to_route('admin.reportes.exportaciones.index');
    }

    public function index(Request $request): Response
    {
        $usuario = $this->usuario($request);
        Gate::authorize('reportes.exportar');

        return Inertia::render('admin/reportes/Exportaciones', [
            'exportaciones' => array_map(fn (array $ficha): array => [
                'uuid' => $ficha['uuid'],
                'titulo' => $ficha['titulo'],
                'formato' => strtoupper((string) $ficha['formato']),
                'estado' => $ficha['estado'],
                'filas' => $ficha['filas'],
                'solicitada' => Formato::fechaHora(CarbonImmutable::parse((string) $ficha['solicitada_en'])),
                'expira' => Formato::fechaHora(CarbonImmutable::parse((string) $ficha['expira_en'])),
                'descarga' => $ficha['estado'] === ArchivosExportacion::LISTA ? $this->archivos->enlaceDescarga($ficha) : null,
            ], $this->archivos->delUsuario($usuario->id)),
            'vigenciaHoras' => ArchivosExportacion::HORAS_VIGENCIA,
        ]);
    }

    /**
     * Descarga con enlace firmado (middleware `signed`). Solo el dueño: la ficha se busca en la carpeta del usuario
     * autenticado, así que un enlace de otra persona responde 404 aunque la firma sea válida.
     */
    public function descargar(Request $request, string $exportacion): BinaryFileResponse
    {
        $usuario = $this->usuario($request);
        Gate::authorize('reportes.exportar');
        $ficha = $this->archivos->ficha($usuario->id, $exportacion);

        abort_if($ficha === null || $ficha['estado'] !== ArchivosExportacion::LISTA || $this->archivos->expirada($ficha), 404);

        $definicion = $this->catalogo->buscar((string) $ficha['reporte']);
        abort_unless($definicion !== null && $definicion->puedeConsultar($usuario), 403);

        // El archivo se generó con las columnas visibles entonces (costos, márgenes, sueldos…): si ya no las puede ver,
        // no se entrega. Fichas anteriores sin la lista se comparan contra todas las columnas del reporte.
        $incluidas = is_array($ficha['columnas'] ?? null)
            ? $ficha['columnas']
            : array_map(fn (Columna $columna): string => $columna->clave, $definicion->columnas());
        abort_if(
            array_diff($incluidas, $this->exportador->clavesColumnas($definicion, $usuario)) !== [],
            403,
            'Tus permisos cambiaron desde que se generó este archivo: genera de nuevo la exportación.',
        );

        return response()->download(
            $this->archivos->rutaAbsoluta($ficha),
            $this->archivos->nombreDescarga($ficha),
            ['Content-Type' => $this->exportador->escritor((string) $ficha['formato'])->tipoMime()],
        );
    }

    private function usuario(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        return $usuario;
    }
}
