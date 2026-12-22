<?php

namespace App\Enums;

/**
 * borrador → activa → retirada. Solo el borrador es editable; activa y retirada son inmutables.
 */
enum EstadoVersionReceta: string
{
    case Borrador = 'borrador';
    case Activa = 'activa';
    case Retirada = 'retirada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Activa => 'Activa',
            self::Retirada => 'Retirada',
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
