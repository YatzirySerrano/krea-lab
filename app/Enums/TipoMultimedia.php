<?php

namespace App\Enums;

/**
 * Tipo de recurso multimedia.
 */
enum TipoMultimedia: string
{
    case Imagen = 'imagen';
    case Video = 'video';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Imagen => 'Imagen',
            self::Video => 'Video',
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
