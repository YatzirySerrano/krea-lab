<?php

namespace App\Enums;

/**
 * Tipos de campo de personalización.
 */
enum TipoOpcionPersonalizacion: string
{
    case Texto = 'texto';
    case TextoLargo = 'texto_largo';
    case Seleccion = 'seleccion';
    case Color = 'color';
    case Archivo = 'archivo';
    case Numero = 'numero';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Texto => 'Texto corto',
            self::TextoLargo => 'Texto largo',
            self::Seleccion => 'Selección',
            self::Color => 'Color',
            self::Archivo => 'Archivo',
            self::Numero => 'Número',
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
