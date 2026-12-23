<?php

namespace App\Services\Reportes\Personal;

use App\Enums\EstadoSolicitudAusencia;
use App\Enums\TipoAusencia;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Filtro;
use App\Services\Reportes\FiltrosReporte;
use App\Services\Reportes\Reporte;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Solicitudes de ausencia que se cruzan con el periodo. El motivo puede contener información de salud: solo se
 * muestra y exporta con `personal.datos_sensibles.consultar`.
 */
class SolicitudesAusencia extends Reporte
{
    public function clave(): string
    {
        return 'personal-ausencias';
    }

    public function titulo(): string
    {
        return 'Solicitudes de ausencia';
    }

    public function descripcion(): string
    {
        return 'Vacaciones, permisos e incapacidades que caen en el periodo, por estado.';
    }

    public function grupo(): string
    {
        return 'Personal';
    }

    public function permisos(): array
    {
        return ['reportes.personal.consultar'];
    }

    public function filtros(): array
    {
        return [
            Filtro::rango(),
            Filtro::seleccion('tipo', 'Tipo', TipoAusencia::opciones()),
            Filtro::seleccion('estado', 'Estado', EstadoSolicitudAusencia::opciones()),
        ];
    }

    public function columnas(): array
    {
        return [
            Columna::texto('numero_empleado', 'Número', 10),
            Columna::texto('empleado', 'Empleado', 30),
            Columna::texto('tipo', 'Tipo', 22),
            Columna::fecha('fecha_inicio', 'Inicio'),
            Columna::fecha('fecha_fin', 'Fin'),
            Columna::entero('dias', 'Días solicitados', true),
            Columna::texto('estado', 'Estado', 14),
            Columna::texto('motivo', 'Motivo', 40)->requiere('personal.datos_sensibles.consultar'),
        ];
    }

    public function fuente(FiltrosReporte $filtros): Builder
    {
        $dias = $filtros->rangoRequerido()->diasComerciales();

        return DB::table('solicitudes_ausencia')
            ->join('empleados', 'empleados.id', '=', 'solicitudes_ausencia.empleado_id')
            ->where('solicitudes_ausencia.fecha_inicio', '<=', $dias['hasta'])->where('solicitudes_ausencia.fecha_fin', '>=', $dias['desde'])
            ->when($filtros->valor('tipo'), fn (Builder $q, string $tipo) => $q->where('solicitudes_ausencia.tipo', $tipo))
            ->when($filtros->valor('estado'), fn (Builder $q, string $estado) => $q->where('solicitudes_ausencia.estado', $estado))
            ->select([
                'solicitudes_ausencia.id', 'empleados.numero_empleado', 'empleados.nombres', 'empleados.apellidos',
                'solicitudes_ausencia.tipo AS tipo_clave', 'solicitudes_ausencia.fecha_inicio', 'solicitudes_ausencia.fecha_fin',
                'solicitudes_ausencia.dias', 'solicitudes_ausencia.estado AS estado_clave', 'solicitudes_ausencia.motivo',
            ])
            ->orderBy('solicitudes_ausencia.fecha_inicio')->orderBy('solicitudes_ausencia.id');
    }

    public function presentar(array $fila): array
    {
        if (array_key_exists('tipo_clave', $fila)) {
            $fila['empleado'] = trim(($fila['nombres'] ?? '').' '.($fila['apellidos'] ?? ''));
            $fila['tipo'] = TipoAusencia::tryFrom((string) $fila['tipo_clave'])?->etiqueta();
            $fila['estado'] = EstadoSolicitudAusencia::tryFrom((string) $fila['estado_clave'])?->etiqueta();
        }

        return $fila;
    }
}
