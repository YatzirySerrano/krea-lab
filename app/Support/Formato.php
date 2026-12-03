<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Presentación de valores en la zona horaria comercial. Los datos se almacenan en UTC.
 */
final class Formato
{
    public static function fechaHora(?CarbonInterface $fecha): ?string
    {
        return $fecha?->copy()->setTimezone(self::zonaHoraria())->format('d/m/Y H:i');
    }

    public static function zonaHoraria(): string
    {
        $zona = config('krea.zona_horaria_comercial');

        return is_string($zona) ? $zona : 'America/Mexico_City';
    }
}
