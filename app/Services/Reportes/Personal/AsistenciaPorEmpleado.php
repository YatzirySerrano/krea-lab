<?php

namespace App\Services\Reportes\Personal;

use App\Enums\EstadoEmpleado;
use App\Enums\EstadoSolicitudAusencia;
use App\Enums\PeriodicidadPago;
use App\Models\CompensacionEmpleado;
use App\Models\Departamento;
use App\Models\Empleado;
use App\Models\RegistroAsistencia;
use App\Models\SolicitudAusencia;
use App\Services\Finanzas\RangoComercial;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Filtro;
use App\Services\Reportes\FiltrosReporte;
use App\Services\Reportes\Reporte;
use App\Support\Decimal;
use Carbon\CarbonImmutable;

/**
 * Asistencia y ausencias por empleado en el periodo. Sin datos personales sensibles; el sueldo vigente solo con
 * `personal.compensaciones.consultar`.
 */
class AsistenciaPorEmpleado extends Reporte
{
    public function clave(): string
    {
        return 'personal-asistencia';
    }

    public function titulo(): string
    {
        return 'Asistencia y ausencias';
    }

    public function descripcion(): string
    {
        return 'Días con asistencia, horas registradas y días de ausencia aprobada por empleado.';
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
            Filtro::seleccion('departamento', 'Departamento', fn (): array => array_values(Departamento::query()->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (Departamento $d): array => ['valor' => (string) $d->id, 'etiqueta' => $d->nombre])->all())),
        ];
    }

    public function columnas(): array
    {
        return [
            Columna::texto('numero_empleado', 'Número', 10),
            Columna::texto('empleado', 'Empleado', 30),
            Columna::texto('departamento', 'Departamento', 20),
            Columna::texto('puesto', 'Puesto', 20),
            Columna::entero('dias_asistencia', 'Días con asistencia', true),
            Columna::entero('registros_abiertos', 'Registros sin salida', true),
            Columna::cantidad('horas', 'Horas registradas', true),
            Columna::entero('dias_ausencia', 'Días de ausencia aprobada', true),
            Columna::centavos('sueldo_base_centavos', 'Sueldo base vigente', false)->requiere('personal.compensaciones.consultar'),
            Columna::texto('periodicidad', 'Periodicidad', 12)->requiere('personal.compensaciones.consultar'),
        ];
    }

    public function notas(): array
    {
        return [
            'Horas = suma de entrada a salida de los registros cerrados del periodo.',
            'Días de ausencia = días naturales de solicitudes aprobadas que caen dentro del periodo.',
        ];
    }

    public function fuente(FiltrosReporte $filtros): array
    {
        $dias = $filtros->rangoRequerido()->diasComerciales();
        $hoy = RangoComercial::diaComercial(CarbonImmutable::now());
        $departamento = $filtros->entero('departamento');

        $empleados = Empleado::query()
            ->with(['departamento:id,nombre', 'puesto:id,nombre'])
            ->where(fn ($q) => $q->where('estado', EstadoEmpleado::Activo)->orWhere('fecha_baja', '>=', $dias['desde']))
            ->when($departamento, fn ($q, int $id) => $q->where('departamento_id', $id))
            ->orderBy('apellidos')->orderBy('nombres')
            ->get();

        $ids = $empleados->modelKeys();
        $asistencia = RegistroAsistencia::query()->whereIn('empleado_id', $ids)
            ->whereBetween('fecha', [$dias['desde'], $dias['hasta']])->get()->groupBy('empleado_id');
        $ausencias = SolicitudAusencia::query()->whereIn('empleado_id', $ids)
            ->where('estado', EstadoSolicitudAusencia::Aprobada)
            ->where('fecha_inicio', '<=', $dias['hasta'])->where('fecha_fin', '>=', $dias['desde'])
            ->get()->groupBy('empleado_id');
        $sueldos = CompensacionEmpleado::query()->whereIn('empleado_id', $ids)
            ->where('vigente_desde', '<=', $hoy)
            ->where(fn ($q) => $q->whereNull('vigente_hasta')->orWhere('vigente_hasta', '>=', $hoy))
            ->orderBy('vigente_desde')->get()->keyBy('empleado_id');

        $desde = CarbonImmutable::parse($dias['desde']);
        $hasta = CarbonImmutable::parse($dias['hasta']);
        $filas = [];

        foreach ($empleados as $empleado) {
            $registros = $asistencia->get($empleado->id, collect());
            $minutos = 0;

            foreach ($registros as $registro) {
                $minutos += $registro->minutosTrabajados() ?? 0;
            }

            $diasAusencia = 0;

            foreach ($ausencias->get($empleado->id, collect()) as $ausencia) {
                $inicio = CarbonImmutable::parse($ausencia->fecha_inicio->toDateString())->max($desde);
                $fin = CarbonImmutable::parse($ausencia->fecha_fin->toDateString())->min($hasta);
                $diasAusencia += (int) $inicio->diffInDays($fin) + 1;
            }

            $sueldo = $sueldos->get($empleado->id);

            $filas[] = [
                'numero_empleado' => $empleado->numero_empleado,
                'empleado' => trim("{$empleado->nombres} {$empleado->apellidos}"),
                'departamento' => $empleado->departamento?->nombre,
                'puesto' => $empleado->puesto?->nombre,
                'dias_asistencia' => $registros->map(fn (RegistroAsistencia $r): string => $r->fecha->toDateString())->unique()->count(),
                'registros_abiertos' => $registros->whereNull('salida_en')->count(),
                'horas' => Decimal::dividir((string) $minutos, '60', 2),
                'dias_ausencia' => $diasAusencia,
                'sueldo_base_centavos' => $sueldo?->sueldo_base_centavos,
                'periodicidad' => $sueldo?->periodicidad instanceof PeriodicidadPago ? $sueldo->periodicidad->etiqueta() : null,
            ];
        }

        return $filas;
    }
}
