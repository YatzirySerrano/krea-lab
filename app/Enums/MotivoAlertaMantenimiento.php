<?php

namespace App\Enums;

enum MotivoAlertaMantenimiento: string
{
    case Horas = 'horas';
    case Dias = 'dias';
    case HorasYDias = 'horas_y_dias';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Horas => 'Por horas de uso',
            self::Dias => 'Por días transcurridos',
            self::HorasYDias => 'Por horas y por días',
        };
    }
}
