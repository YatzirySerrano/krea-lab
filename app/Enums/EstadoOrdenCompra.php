<?php

namespace App\Enums;

/**
 * Estados de una orden de compra.
 */
enum EstadoOrdenCompra: string
{
    case Borrador = 'borrador';
    case Enviada = 'enviada';
    case RecibidaParcial = 'recibida_parcial';
    case Recibida = 'recibida';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Enviada => 'Enviada al proveedor',
            self::RecibidaParcial => 'Recibida parcialmente',
            self::Recibida => 'Recibida',
            self::Cancelada => 'Cancelada',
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
