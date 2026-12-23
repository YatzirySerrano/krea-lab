<?php

namespace App\Actions\Produccion;

use App\Enums\EstadoOrdenProduccion;
use App\Models\Maquina;
use App\Models\OrdenProduccion;
use App\Models\User;

/**
 * Regla de PRODUCTION.md §4: un mantenimiento iniciado o una incidencia que deja la máquina fuera de servicio
 * pausa las OP en proceso asignadas a esa máquina (motivo registrado en sus eventos).
 */
class PausarOrdenesPorMaquina
{
    public function __construct(private readonly GestionarOrdenesProduccion $ordenes) {}

    /**
     * @return int Órdenes pausadas.
     */
    public function ejecutar(Maquina $maquina, string $motivo, ?User $usuario = null): int
    {
        $ordenes = OrdenProduccion::query()
            ->where('maquina_id', $maquina->id)
            ->where('estado', EstadoOrdenProduccion::EnProceso->value)
            ->get();

        foreach ($ordenes as $orden) {
            $this->ordenes->pausar($orden, "Máquina {$maquina->codigo} no disponible: {$motivo}", $usuario);
        }

        return $ordenes->count();
    }
}
