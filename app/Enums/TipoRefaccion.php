<?php

namespace App\Enums;

enum TipoRefaccion: string
{
    case Refaccion = 'refaccion';
    case Accesorio = 'accesorio';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Refaccion => 'Refacción',
            self::Accesorio => 'Accesorio',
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
