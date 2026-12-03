<?php

namespace App\Enums;

/**
 * Magnitud física de una unidad de medida.
 */
enum MagnitudUnidad: string
{
    case Masa = 'masa';
    case Longitud = 'longitud';
    case Superficie = 'superficie';
    case Volumen = 'volumen';
    case Unidad = 'unidad';
    case Tiempo = 'tiempo';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Masa => 'Masa',
            self::Longitud => 'Longitud',
            self::Superficie => 'Superficie',
            self::Volumen => 'Volumen',
            self::Unidad => 'Unidad',
            self::Tiempo => 'Tiempo',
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
