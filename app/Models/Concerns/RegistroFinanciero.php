<?php

namespace App\Models\Concerns;

use App\Models\Builders\ConsultaFinanciera;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use LogicException;

/**
 * Primera capa de inmutabilidad de registros financieros (FINANCIAL_RULES §11): nunca se borran y, una vez
 * registrados, solo cambian columnas de estado y saldo. El modelo declara las columnas que sí pueden cambiar en
 * `columnasMutables()`; una lista vacía significa registro de solo inserción.
 *
 * @mixin Model
 */
trait RegistroFinanciero
{
    public static function bootRegistroFinanciero(): void
    {
        static::deleting(function (): never {
            throw new LogicException('Registro financiero inmutable: no se puede eliminar; cancela con reversa.');
        });

        static::updating(function (Model $modelo): void {
            /** @var Model&self $modelo */
            $mutables = [...$modelo->columnasMutables(), 'updated_at'];
            $prohibidas = array_diff(array_keys($modelo->getDirty()), $mutables);

            if ($prohibidas !== []) {
                throw new LogicException('Registro financiero inmutable: no se pueden modificar '.implode(', ', $prohibidas).'.');
            }
        });
    }

    /**
     * Columnas que pueden cambiar después de registrarse (estado, saldos, datos de cancelación).
     *
     * @return list<string>
     */
    abstract public function columnasMutables(): array;

    /**
     * @param  Builder  $query
     * @return ConsultaFinanciera<$this>
     */
    public function newEloquentBuilder($query): ConsultaFinanciera
    {
        return (new ConsultaFinanciera($query))->setModel($this);
    }
}
