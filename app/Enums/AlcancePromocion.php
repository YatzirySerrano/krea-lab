<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Sobre qué líneas actúa una promoción.
 */
enum AlcancePromocion: string
{
    use OpcionesEnum;

    case Pedido = 'pedido';
    case Productos = 'productos';
    case Categorias = 'categorias';
    case Colecciones = 'colecciones';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pedido => 'Toda la compra',
            self::Productos => 'Productos',
            self::Categorias => 'Categorías',
            self::Colecciones => 'Colecciones',
        };
    }

    public function tipoObjetivo(): ?TipoObjetivoPromocion
    {
        return match ($this) {
            self::Pedido => null,
            self::Productos => TipoObjetivoPromocion::Producto,
            self::Categorias => TipoObjetivoPromocion::Categoria,
            self::Colecciones => TipoObjetivoPromocion::Coleccion,
        };
    }
}
