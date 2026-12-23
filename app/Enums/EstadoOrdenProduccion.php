<?php

namespace App\Enums;

use App\Enums\Concerns\MaquinaEstados;
use App\Enums\Concerns\OpcionesEnum;

/**
 * Máquina de estados de la orden de producción (PRODUCTION.md §1.2).
 *
 * borrador → planificada → en_cola (liberada) → en_proceso ⇄ pausada → control_calidad → terminada | rechazada.
 * Se cancela desde borrador, planificada y en_cola (sin consumos) o desde en_proceso/pausada (con permiso
 * `produccion.ordenes.cancelar_en_proceso`; el material consumido sale como merma). Terminada, rechazada y
 * cancelada son finales.
 */
enum EstadoOrdenProduccion: string
{
    use MaquinaEstados, OpcionesEnum;

    case Borrador = 'borrador';
    case Planificada = 'planificada';
    case EnCola = 'en_cola';
    case EnProceso = 'en_proceso';
    case Pausada = 'pausada';
    case ControlCalidad = 'control_calidad';
    case Terminada = 'terminada';
    case Rechazada = 'rechazada';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Planificada => 'Planificada',
            self::EnCola => 'Liberada (en cola)',
            self::EnProceso => 'En proceso',
            self::Pausada => 'Pausada',
            self::ControlCalidad => 'Control de calidad',
            self::Terminada => 'Terminada',
            self::Rechazada => 'Rechazada',
            self::Cancelada => 'Cancelada',
        };
    }

    /**
     * @return list<self>
     */
    public function transicionesPermitidas(): array
    {
        return match ($this) {
            self::Borrador => [self::Planificada, self::Cancelada],
            self::Planificada => [self::EnCola, self::Cancelada],
            self::EnCola => [self::EnProceso, self::Cancelada],
            self::EnProceso => [self::Pausada, self::ControlCalidad, self::Cancelada],
            self::Pausada => [self::EnProceso, self::Cancelada],
            self::ControlCalidad => [self::Terminada, self::Rechazada],
            self::Terminada, self::Rechazada, self::Cancelada => [],
        };
    }

    /**
     * Estados con material ya consumido (producción en proceso).
     */
    public function tieneConsumos(): bool
    {
        return in_array($this, [self::EnProceso, self::Pausada, self::ControlCalidad], true);
    }

    /**
     * Estados en los que se registran tiempos y consumo real.
     */
    public function admiteAvance(): bool
    {
        return in_array($this, [self::EnProceso, self::Pausada], true);
    }

    /**
     * @return list<self>
     */
    public static function activos(): array
    {
        return array_values(array_filter(self::cases(), fn (self $estado): bool => ! $estado->esFinal()));
    }
}
