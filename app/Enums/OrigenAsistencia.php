<?php

namespace App\Enums;

/**
 * Origen de un registro de asistencia. Hoy solo existe la captura manual en el ERP.
 */
enum OrigenAsistencia: string
{
    case Manual = 'manual';
    case Correccion = 'correccion';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Manual => 'Captura manual',
            self::Correccion => 'Corrección manual',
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
