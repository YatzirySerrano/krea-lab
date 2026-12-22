<?php

namespace App\Http\Controllers\Admin\Personal\Concerns;

use App\Models\Empleado;
use Carbon\CarbonInterface;

/**
 * Presentación común de las pantallas de personal. Las columnas DATE se muestran tal cual (sin zona);
 * las marcas de tiempo, en la zona comercial con `Formato`.
 */
trait PresentaPersonal
{
    protected function fecha(?CarbonInterface $fecha): ?string
    {
        return $fecha?->format('d/m/Y');
    }

    protected function fechaIso(?CarbonInterface $fecha): ?string
    {
        return $fecha?->format('Y-m-d');
    }

    /**
     * @return array{id: int, numero_empleado: string, nombre: string}
     */
    protected function resumenEmpleado(Empleado $empleado): array
    {
        return [
            'id' => $empleado->id,
            'numero_empleado' => $empleado->numero_empleado,
            'nombre' => $empleado->nombre_completo,
        ];
    }

    /**
     * Empleados activos para selectores (sin datos sensibles).
     *
     * @return list<array{valor: string, etiqueta: string}>
     */
    protected function opcionesEmpleados(bool $soloActivos = true, ?int $excluir = null): array
    {
        return array_values(Empleado::query()
            ->when($soloActivos, fn ($q) => $q->activos())
            ->when($excluir !== null, fn ($q) => $q->whereKeyNot($excluir))
            ->orderBy('apellidos')
            ->orderBy('nombres')
            ->get(['id', 'numero_empleado', 'nombres', 'apellidos'])
            ->map(fn (Empleado $empleado): array => [
                'valor' => (string) $empleado->id,
                'etiqueta' => "{$empleado->apellidos} {$empleado->nombres} ({$empleado->numero_empleado})",
            ])
            ->all());
    }
}
