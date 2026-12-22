<?php

namespace App\Enums;

/**
 * Tipos de ausencia que puede solicitar un empleado.
 */
enum TipoAusencia: string
{
    case Vacaciones = 'vacaciones';
    case PermisoConGoce = 'permiso_con_goce';
    case PermisoSinGoce = 'permiso_sin_goce';
    case Incapacidad = 'incapacidad';
    case Otra = 'otra';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Vacaciones => 'Vacaciones',
            self::PermisoConGoce => 'Permiso con goce de sueldo',
            self::PermisoSinGoce => 'Permiso sin goce de sueldo',
            self::Incapacidad => 'Incapacidad',
            self::Otra => 'Otra ausencia',
        };
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    public static function opciones(): array
    {
        return array_map(fn (self $caso): array => ['valor' => $caso->value, 'etiqueta' => $caso->etiqueta()], self::cases());
    }
}
