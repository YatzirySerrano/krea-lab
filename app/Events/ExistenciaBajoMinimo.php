<?php

namespace App\Events;

use App\Models\ArticuloInventario;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * La existencia total de un artículo cruzó por debajo de su stock mínimo.
 */
class ExistenciaBajoMinimo
{
    use Dispatchable;

    public function __construct(public ArticuloInventario $articulo, public string $existenciaTotal) {}
}
