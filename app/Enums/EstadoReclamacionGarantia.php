<?php

namespace App\Enums;

use App\Enums\Concerns\MaquinaEstados;
use App\Enums\Concerns\OpcionesEnum;

/**
 * Ciclo de una reclamación de garantía: solicitada → en diagnóstico → resuelta | rechazada. Se cancela antes de
 * resolverse. Resuelta, rechazada y cancelada son finales.
 */
enum EstadoReclamacionGarantia: string
{
    use MaquinaEstados, OpcionesEnum;

    case Solicitada = 'solicitada';
    case EnDiagnostico = 'en_diagnostico';
    case Resuelta = 'resuelta';
    case Rechazada = 'rechazada';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Solicitada => 'Solicitada',
            self::EnDiagnostico => 'En diagnóstico',
            self::Resuelta => 'Resuelta',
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
            self::Solicitada => [self::EnDiagnostico, self::Rechazada, self::Cancelada],
            self::EnDiagnostico => [self::Resuelta, self::Rechazada, self::Cancelada],
            self::Resuelta, self::Rechazada, self::Cancelada => [],
        };
    }

    /**
     * @return list<self>
     */
    public static function activos(): array
    {
        return [self::Solicitada, self::EnDiagnostico];
    }
}
