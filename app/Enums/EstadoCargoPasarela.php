<?php

namespace App\Enums;

/**
 * Estado de un cargo según la pasarela (docs/OPENPAY.md §3.6). Es el estado del lado de Openpay; el estado propio
 * del intento vive en `EstadoIntentoPago`.
 */
enum EstadoCargoPasarela: string
{
    case EnProgreso = 'in_progress';
    case Completado = 'completed';
    case PendienteCargo = 'charge_pending';
    case Fallido = 'failed';
    case Cancelado = 'cancelled';
    case Reembolsado = 'refunded';
    case ContracargoPendiente = 'chargeback_pending';
    case ContracargoAceptado = 'chargeback_accepted';
    case ContracargoAjuste = 'chargeback_adjustment';
    case Desconocido = 'desconocido';

    public static function desdePasarela(?string $valor): self
    {
        return self::tryFrom(strtolower((string) $valor)) ?? self::Desconocido;
    }

    public function esContracargo(): bool
    {
        return in_array($this, [self::ContracargoPendiente, self::ContracargoAceptado, self::ContracargoAjuste], true);
    }
}
