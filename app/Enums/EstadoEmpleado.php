<?php

namespace App\Enums;

/**
 * Estados laborales de un empleado.
 */
enum EstadoEmpleado: string
{
    case Activo = 'activo';
    case Baja = 'baja';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Activo => 'Activo',
            self::Baja => 'Baja',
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
