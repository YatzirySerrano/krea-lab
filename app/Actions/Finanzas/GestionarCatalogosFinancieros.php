<?php

namespace App\Actions\Finanzas;

use App\Models\CategoriaFinanciera;
use App\Models\CuentaFinanciera;
use App\Models\MovimientoFinanciero;
use App\Models\PeriodoFinanciero;
use App\Models\Presupuesto;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Cuentas financieras, categorías y presupuestos. La auditoría la registra el trait `Auditable` de cada modelo.
 *
 * El saldo inicial de una cuenta solo se edita mientras no tenga movimientos; después, el saldo se corrige con
 * movimientos. Las categorías de sistema no cambian de clave, tipo ni sección, ni se desactivan.
 */
class GestionarCatalogosFinancieros
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function crearCuenta(array $datos, User $usuario): CuentaFinanciera
    {
        $cuenta = new CuentaFinanciera;
        $cuenta->fill($datos + ['activa' => true]);
        $cuenta->moneda = 'MXN';
        $cuenta->creado_por = $usuario->id;
        $cuenta->save();

        return $cuenta;
    }

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function actualizarCuenta(CuentaFinanciera $cuenta, array $datos): CuentaFinanciera
    {
        $cuenta->fill($datos);

        if ($cuenta->isDirty(['saldo_inicial_centavos', 'fecha_saldo_inicial', 'tipo'])
            && MovimientoFinanciero::query()->where('cuenta_financiera_id', $cuenta->id)->exists()) {
            throw ValidationException::withMessages(['saldo_inicial' => 'La cuenta ya tiene movimientos: el saldo inicial, su fecha y el tipo no se modifican.']);
        }

        $cuenta->save();

        return $cuenta;
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function crearCategoria(array $datos): CategoriaFinanciera
    {
        return CategoriaFinanciera::query()->create($datos + ['activa' => true]);
    }

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function actualizarCategoria(CategoriaFinanciera $categoria, array $datos): CategoriaFinanciera
    {
        $categoria->fill($datos);

        if ($categoria->es_sistema && ($categoria->isDirty(['clave', 'tipo_resultado', 'seccion_flujo']) || ! $categoria->activa)) {
            throw ValidationException::withMessages(['clave' => 'Las categorías de sistema solo admiten cambio de nombre.']);
        }

        $categoria->save();

        return $categoria;
    }

    public function guardarPresupuesto(PeriodoFinanciero $periodo, CategoriaFinanciera $categoria, int $montoCentavos, ?string $notas, User $usuario): Presupuesto
    {
        $presupuesto = Presupuesto::query()->firstOrNew(['periodo_financiero_id' => $periodo->id, 'categoria_financiera_id' => $categoria->id]);
        $presupuesto->fill(['monto_centavos' => $montoCentavos, 'notas' => $notas]);
        $presupuesto->creado_por ??= $usuario->id;
        $presupuesto->save();

        return $presupuesto;
    }
}
