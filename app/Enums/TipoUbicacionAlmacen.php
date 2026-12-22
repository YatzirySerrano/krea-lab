<?php

namespace App\Enums;

/**
 * Tipos de ubicación interna de un almacén.
 */
enum TipoUbicacionAlmacen: string
{
    case Zona = 'zona';
    case Estante = 'estante';
    case Anaquel = 'anaquel';
    case Contenedor = 'contenedor';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Zona => 'Zona',
            self::Estante => 'Estante',
            self::Anaquel => 'Anaquel o repisa',
            self::Contenedor => 'Contenedor o caja',
            self::Otro => 'Otro',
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
