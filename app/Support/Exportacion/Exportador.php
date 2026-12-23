<?php

namespace App\Support\Exportacion;

use App\Models\User;
use App\Services\Auditoria\RegistradorAuditoria;
use App\Services\Configuracion\ServicioConfiguracion;
use App\Services\Reportes\Columna;
use App\Services\Reportes\EjecutorReporte;
use App\Services\Reportes\FiltrosReporte;
use App\Services\Reportes\Reporte;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Genera el archivo de un reporte (CSV o XLSX) con las mismas filas, totales y columnas visibles que la pantalla, y
 * registra la exportación en la bitácora (qué reporte, formato, filtros y número de filas; nunca los datos).
 */
class Exportador
{
    /** Hasta este número de filas el archivo se descarga al momento; arriba se genera en cola. */
    public const int LIMITE_INMEDIATO = 2000;

    /** Máximo de filas por exportación: arriba se pide acotar los filtros. */
    public const int LIMITE_MAXIMO = 50000;

    public const array FORMATOS = ['csv' => 'CSV', 'xlsx' => 'Excel (XLSX)'];

    /**
     * Los límites son parámetros para poder probar la exportación en cola sin generar miles de registros.
     */
    public function __construct(
        private readonly EjecutorReporte $ejecutor,
        private readonly RegistradorAuditoria $auditoria,
        private readonly ServicioConfiguracion $configuracion,
        public readonly int $limiteInmediato = self::LIMITE_INMEDIATO,
        public readonly int $limiteMaximo = self::LIMITE_MAXIMO,
    ) {}

    public function escritor(string $formato): EscritorTabla
    {
        return match ($formato) {
            'csv' => new EscritorCsv,
            'xlsx' => new EscritorXlsx,
            default => throw new InvalidArgumentException("Formato de exportación no admitido: {$formato}"),
        };
    }

    /**
     * Claves de las columnas que el usuario puede ver hoy (las que lleva el archivo). La descarga en cola las compara
     * con las guardadas al generar para no entregar costos o sueldos a quien perdió el permiso.
     *
     * @return list<string>
     */
    public function clavesColumnas(Reporte $reporte, User $usuario): array
    {
        return array_map(fn (Columna $columna): string => $columna->clave, $this->ejecutor->columnas($reporte, $usuario));
    }

    /**
     * Escribe el archivo en `$ruta` y devuelve cuántas filas de datos escribió (sin encabezado ni total).
     */
    public function generar(Reporte $reporte, FiltrosReporte $filtros, User $usuario, string $formato, string $ruta): int
    {
        $columnas = $this->ejecutor->columnas($reporte, $usuario);
        $escritor = $this->escritor($formato);
        $escritor->abrir($ruta);
        $escritor->encabezados($columnas);

        $filas = $this->ejecutor->recorrer(
            $reporte, $filtros, $usuario,
            fn (array $fila) => $escritor->fila($columnas, $fila),
            $this->limiteMaximo,
        );

        $totales = $this->ejecutor->totales($reporte, $filtros, $usuario);

        if ($totales !== null && $filas > 0) {
            $escritor->fila($columnas, $totales, esTotal: true);
        }

        $escritor->cerrar($this->metadatos($reporte, $filtros, $usuario, $filas));

        return $filas;
    }

    /**
     * Hoja de metadatos: datos de la empresa (configuración), reporte, filtros, generación y columnas omitidas.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function metadatos(Reporte $reporte, FiltrosReporte $filtros, User $usuario, int $filas): array
    {
        $empresa = $this->configuracion->grupo('empresa');
        $nombreEmpresa = $empresa['nombre_comercial'] ?? $empresa['razon_social'] ?? null;
        $metadatos = [];

        if (is_string($nombreEmpresa) && $nombreEmpresa !== '') {
            $metadatos[] = ['Empresa', $nombreEmpresa];
        }

        $metadatos[] = ['Reporte', $reporte->titulo()];
        $metadatos[] = ['Descripción', $reporte->descripcion()];

        foreach ($filtros->descripcion($reporte) as $filtro) {
            $metadatos[] = ["Filtro: {$filtro['etiqueta']}", $filtro['valor']];
        }

        $metadatos[] = ['Generado', (string) Formato::fechaHora(CarbonImmutable::now()).' ('.Formato::zonaHoraria().')'];
        $metadatos[] = ['Generado por', $usuario->name];
        $metadatos[] = ['Filas', (string) $filas];

        $omitidas = array_map(
            fn (Columna $c): string => $c->titulo,
            array_values(array_filter($reporte->columnas(), fn (Columna $c): bool => ! $c->visiblePara($usuario))),
        );

        if ($omitidas !== []) {
            $metadatos[] = ['Columnas omitidas por permisos', implode(', ', $omitidas)];
        }

        $metadatos[] = ['Importes', 'Pesos mexicanos (MXN) con 2 decimales.'];

        foreach ($reporte->notas() as $indice => $nota) {
            $metadatos[] = [$indice === 0 ? 'Notas' : '', $nota];
        }

        if ($reporte->leyenda() !== null) {
            $metadatos[] = ['Leyenda', (string) $reporte->leyenda()];
        }

        return $metadatos;
    }

    /**
     * @param  'inmediata'|'en_cola'|'impresion'  $modo
     */
    public function auditar(Reporte $reporte, FiltrosReporte $filtros, User $usuario, string $formato, string $modo, int $filas): void
    {
        $this->auditoria->registrar(
            accion: 'exportar',
            modulo: 'reportes',
            descripcion: "Exportación de «{$reporte->titulo()}» ({$formato})",
            contexto: [
                'reporte' => $reporte->clave(),
                'formato' => $formato,
                'modo' => $modo,
                'filas' => $filas,
                'filtros' => $filtros->aArreglo(),
                'columnas_omitidas' => array_values(array_map(
                    fn (Columna $c): string => $c->clave,
                    array_filter($reporte->columnas(), fn (Columna $c): bool => ! $c->visiblePara($usuario)),
                )),
            ],
            usuario: $usuario,
        );
    }
}
