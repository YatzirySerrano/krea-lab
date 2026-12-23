<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Tipo de objetivo de una regla de promoción.
 */
enum TipoObjetivoPromocion: string
{
    use OpcionesEnum;

    case Producto = 'producto';
    case Categoria = 'categoria';
    case Coleccion = 'coleccion';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Producto => 'Producto',
            self::Categoria => 'Categoría',
            self::Coleccion => 'Colección',
        };
    }
}
