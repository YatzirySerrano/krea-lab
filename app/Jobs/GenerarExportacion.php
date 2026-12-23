<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\ExportacionLista;
use App\Services\Reportes\CatalogoReportes;
use App\Services\Reportes\FiltrosReporte;
use App\Support\Exportacion\ArchivosExportacion;
use App\Support\Exportacion\Exportador;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Genera en cola una exportación grande. Vuelve a validar permisos con el estado actual del usuario (si perdió el
 * acceso entre la solicitud y la ejecución, la exportación falla) y vuelve a calcular las columnas visibles.
 * Al terminar notifica al usuario con un enlace firmado y temporal.
 */
class GenerarExportacion implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    /**
     * @param  array<string, string>  $filtros
     */
    public function __construct(
        public int $usuarioId,
        public string $uuid,
        public string $reporte,
        public array $filtros,
        public string $formato,
    ) {}

    public function handle(CatalogoReportes $catalogo, Exportador $exportador, ArchivosExportacion $archivos): void
    {
        $ficha = $archivos->ficha($this->usuarioId, $this->uuid);
        $usuario = User::query()->find($this->usuarioId);
        $reporte = $catalogo->buscar($this->reporte);

        if ($ficha === null) {
            return;
        }

        if ($usuario === null || ! $usuario->activo || $reporte === null || ! $reporte->puedeConsultar($usuario) || ! $usuario->can('reportes.exportar')) {
            $archivos->marcar($ficha, ArchivosExportacion::FALLIDA);

            return;
        }

        $filas = $exportador->generar($reporte, FiltrosReporte::validar($reporte, $this->filtros), $usuario, $this->formato, $archivos->rutaAbsoluta($ficha));
        $ficha = $archivos->marcar($ficha, ArchivosExportacion::LISTA, $filas, $exportador->clavesColumnas($reporte, $usuario));

        $usuario->notify(new ExportacionLista($ficha, $archivos->enlaceDescarga($ficha)));
    }

    public function failed(?Throwable $error): void
    {
        $archivos = app(ArchivosExportacion::class);
        $ficha = $archivos->ficha($this->usuarioId, $this->uuid);

        if ($ficha !== null) {
            $archivos->marcar($ficha, ArchivosExportacion::FALLIDA);
        }
    }
}
