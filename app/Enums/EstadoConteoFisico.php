<?php

namespace App\Enums;

/**
 * Estados de un conteo físico: borrador → en_conteo → cerrado, o cancelado antes de cerrar.
 */
enum EstadoConteoFisico: string
{
    case Borrador = 'borrador';
    case EnConteo = 'en_conteo';
    case Cerrado = 'cerrado';
    case Cancelado = 'cancelado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::EnConteo => 'En conteo',
            self::Cerrado => 'Cerrado',
            self::Cancelado => 'Cancelado',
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
