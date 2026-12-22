<?php

namespace App\Enums;

/**
 * Tipos de producto. Un producto "con variantes" es cualquier tipo con más de una variante.
 */
enum TipoProducto: string
{
    case Terminado = 'terminado';
    case BajoPedido = 'bajo_pedido';
    case Personalizable = 'personalizable';
    case Servicio = 'servicio';
    case Paquete = 'paquete';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Terminado => 'Producto terminado',
            self::BajoPedido => 'Fabricado bajo pedido',
            self::Personalizable => 'Personalizable',
            self::Servicio => 'Servicio de fabricación o personalización',
            self::Paquete => 'Paquete (conjunto de otros productos)',
        };
    }

    /**
     * Un paquete no tiene existencias propias: su disponibilidad sale de sus componentes.
     */
    public function esPaquete(): bool
    {
        return $this === self::Paquete;
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    public static function opciones(): array
    {
        return array_map(fn (self $caso): array => ['valor' => $caso->value, 'etiqueta' => $caso->etiqueta()], self::cases());
    }
}
