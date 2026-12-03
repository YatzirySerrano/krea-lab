<?php

namespace App\Models\Builders;

use App\Models\RegistroAuditoria;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Builder de la bitácora: impide modificaciones masivas que omitirían los eventos del modelo.
 * La base de datos tiene además triggers que rechazan UPDATE y DELETE (ver migración).
 *
 * @extends Builder<RegistroAuditoria>
 */
class ConsultaAuditoria extends Builder
{
    /**
     * @param  array<mixed>  $values
     */
    public function update(array $values): int
    {
        throw new LogicException('Los registros de auditoría son inmutables.');
    }

    /**
     * @param  array<mixed>  $values
     * @param  array<mixed>|string  $uniqueBy
     * @param  array<mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): int
    {
        throw new LogicException('Los registros de auditoría son inmutables.');
    }

    public function delete(): mixed
    {
        throw new LogicException('Los registros de auditoría no se pueden eliminar desde la aplicación.');
    }

    public function forceDelete(): mixed
    {
        throw new LogicException('Los registros de auditoría no se pueden eliminar desde la aplicación.');
    }

    /**
     * @param  array<mixed>  $extra
     */
    public function increment($column, $amount = 1, array $extra = []): int
    {
        throw new LogicException('Los registros de auditoría son inmutables.');
    }

    /**
     * @param  array<mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): int
    {
        throw new LogicException('Los registros de auditoría son inmutables.');
    }

    public function truncate(): never
    {
        throw new LogicException('La bitácora de auditoría no se puede vaciar desde la aplicación.');
    }
}
