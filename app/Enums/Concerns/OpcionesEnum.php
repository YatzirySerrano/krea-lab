<?php

namespace App\Enums\Concerns;

/**
 * Opciones para selectores (`valor`/`etiqueta`) de enums con método `etiqueta()`.
 */
trait OpcionesEnum
{
    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    public static function opciones(): array
    {
        return array_map(fn (self $caso): array => ['valor' => $caso->value, 'etiqueta' => $caso->etiqueta()], self::cases());
    }
}
