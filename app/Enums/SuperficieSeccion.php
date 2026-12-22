<?php

namespace App\Enums;

/**
 * Superficie de color de una sección (tokens de marca del contrato `contenido.ts`).
 */
enum SuperficieSeccion: string
{
    case Marino = 'marino';
    case Crema = 'crema';
    case Blanco = 'blanco';
    case Agua = 'agua';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Marino => 'Marino',
            self::Crema => 'Crema',
            self::Blanco => 'Blanco',
            self::Agua => 'Agua',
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
