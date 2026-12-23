<?php

namespace App\Actions\PuntoVenta;

use App\Enums\TipoCuentaFinanciera;
use App\Models\Caja;
use App\Models\CuentaFinanciera;
use App\Models\SesionCaja;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta y edición de cajas. La cuenta de efectivo debe ser de tipo `caja` y exclusiva de la caja; tarjeta y
 * transferencia deben ser cuentas distintas de tipo banco o pasarela. Con una sesión abierta no se cambian las
 * cuentas ni el almacén (el corte se calcula sobre esa cuenta). Auditoría con el trait `Auditable`.
 */
class GestionarCajas
{
    /**
     * @param  array{nombre: string, clave: string, almacen_id: int, cuenta_efectivo_id: int, cuenta_tarjeta_id: int|null, cuenta_transferencia_id: int|null, activa: bool}  $datos
     *
     * @throws ValidationException
     */
    public function guardar(array $datos, User $usuario, ?Caja $caja = null): Caja
    {
        $this->validarCuentas($datos);

        return DB::transaction(function () use ($datos, $usuario, $caja): Caja {
            if ($caja !== null) {
                $caja = Caja::query()->whereKey($caja->id)->lockForUpdate()->firstOrFail();
                $abierta = SesionCaja::query()->where('caja_abierta_id', $caja->id)->exists();
                $cambiaCuentas = array_diff_assoc(
                    array_map(fn (mixed $v): string => (string) $v, array_intersect_key($datos, array_flip(['almacen_id', 'cuenta_efectivo_id', 'cuenta_tarjeta_id', 'cuenta_transferencia_id']))),
                    array_map(fn (mixed $v): string => (string) $v, $caja->only(['almacen_id', 'cuenta_efectivo_id', 'cuenta_tarjeta_id', 'cuenta_transferencia_id'])),
                ) !== [];

                if ($abierta && ($cambiaCuentas || ! $datos['activa'])) {
                    throw ValidationException::withMessages(['caja' => 'La caja tiene una sesión abierta: haz el corte antes de cambiar sus cuentas, almacén o estado.']);
                }
            }

            $caja ??= new Caja(['activa' => true]);
            $nueva = ! $caja->exists;
            $caja->fill($datos);

            if ($nueva) {
                $caja->forceFill(['creado_por' => $usuario->id]);
            }

            $caja->save();

            return $caja;
        });
    }

    /**
     * @param  array{cuenta_efectivo_id: int, cuenta_tarjeta_id: int|null, cuenta_transferencia_id: int|null}  $datos
     *
     * @throws ValidationException
     */
    private function validarCuentas(array $datos): void
    {
        $efectivo = CuentaFinanciera::query()->findOrFail($datos['cuenta_efectivo_id']);

        if ($efectivo->tipo !== TipoCuentaFinanciera::Caja) {
            throw ValidationException::withMessages(['cuenta_efectivo_id' => 'La cuenta de efectivo debe ser de tipo caja.']);
        }

        foreach (['cuenta_tarjeta_id', 'cuenta_transferencia_id'] as $campo) {
            if ($datos[$campo] === null) {
                continue;
            }

            $cuenta = CuentaFinanciera::query()->findOrFail($datos[$campo]);

            if (! in_array($cuenta->tipo, [TipoCuentaFinanciera::Banco, TipoCuentaFinanciera::Pasarela], true)) {
                throw ValidationException::withMessages([$campo => 'Debe ser una cuenta de banco o pasarela.']);
            }
        }
    }
}
