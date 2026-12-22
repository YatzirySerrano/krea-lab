<?php

namespace App\Models\Builders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Builder de registros comerciales y financieros: impide borrados y modificaciones masivas que omitirían los
 * eventos del modelo. Las actualizaciones individuales (`save()`) se permiten y el modelo valida que solo
 * cambien estado y saldos; los triggers de la base de datos protegen importes ante SQL directo.
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class ConsultaFinanciera extends Builder
{
    /**
     * @param  array<mixed>  $values
     * @param  array<mixed>|string  $uniqueBy
     * @param  array<mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): int
    {
        throw new LogicException('Registro financiero: no se admiten operaciones masivas.');
    }

    public function delete(): mixed
    {
        throw new LogicException('Registro financiero: no se puede eliminar; cancela con reversa.');
    }

    public function forceDelete(): mixed
    {
        throw new LogicException('Registro financiero: no se puede eliminar; cancela con reversa.');
    }

    /**
     * @param  array<mixed>  $extra
     */
    public function increment($column, $amount = 1, array $extra = []): int
    {
        throw new LogicException('Registro financiero: no se admiten operaciones masivas.');
    }

    /**
     * @param  array<mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): int
    {
        throw new LogicException('Registro financiero: no se admiten operaciones masivas.');
    }

    public function truncate(): never
    {
        throw new LogicException('Registro financiero: la tabla no se puede vaciar.');
    }
}
