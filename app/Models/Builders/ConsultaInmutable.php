<?php

namespace App\Models\Builders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Builder para tablas de solo inserción (movimientos de inventario, historiales). Rechaza operaciones
 * masivas de modificación o borrado. Los triggers de base de datos cubren las consultas directas.
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class ConsultaInmutable extends Builder
{
    /**
     * @param  array<mixed>  $values
     */
    public function update(array $values): int
    {
        throw new LogicException('Este registro es inmutable; registra un movimiento compensatorio.');
    }

    /**
     * @param  array<mixed>  $values
     * @param  array<mixed>|string  $uniqueBy
     * @param  array<mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): int
    {
        throw new LogicException('Este registro es inmutable.');
    }

    public function delete(): mixed
    {
        throw new LogicException('Este registro es inmutable; no se puede eliminar.');
    }

    public function forceDelete(): mixed
    {
        throw new LogicException('Este registro es inmutable; no se puede eliminar.');
    }

    /**
     * @param  array<mixed>  $extra
     */
    public function increment($column, $amount = 1, array $extra = []): int
    {
        throw new LogicException('Este registro es inmutable.');
    }

    /**
     * @param  array<mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): int
    {
        throw new LogicException('Este registro es inmutable.');
    }

    public function truncate(): never
    {
        throw new LogicException('Esta tabla es de solo inserción.');
    }
}
