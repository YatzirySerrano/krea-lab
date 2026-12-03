<?php

namespace App\Enums;

/**
 * Cómo se presenta un atributo.
 */
enum TipoAtributo: string
{
    case Seleccion = 'seleccion';
    case Color = 'color';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Seleccion => 'Selección',
            self::Color => 'Color',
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
