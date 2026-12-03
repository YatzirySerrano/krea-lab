<?php

namespace App\Enums;

/**
 * Qué representa un artículo de inventario.
 */
enum TipoArticuloInventario: string
{
    case Material = 'material';
    case VarianteProducto = 'variante_producto';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Material => 'Material',
            self::VarianteProducto => 'Producto',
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
