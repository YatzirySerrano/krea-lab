<?php

namespace App\Enums;

/**
 * Tipo de página administrable. Determina su ruta pública.
 */
enum TipoPagina: string
{
    case Inicio = 'inicio';
    case Servicio = 'servicio';
    case Institucional = 'institucional';
    case Legal = 'legal';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Inicio => 'Inicio',
            self::Servicio => 'Servicio',
            self::Institucional => 'Institucional',
            self::Legal => 'Legal',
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
