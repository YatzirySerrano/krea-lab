<?php

namespace Database\Factories;

use App\Models\Almacen;
use App\Models\Caja;
use App\Models\CuentaFinanciera;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Caja>
 */
class CajaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Caja '.fake()->unique()->numberBetween(1, 99999),
            'clave' => 'CJ'.fake()->unique()->numberBetween(1, 999999),
            'almacen_id' => Almacen::factory(),
            'cuenta_efectivo_id' => CuentaFinanciera::factory()->caja(),
            'cuenta_tarjeta_id' => null,
            'cuenta_transferencia_id' => null,
            'activa' => true,
        ];
    }

    /**
     * Con cuentas bancarias para tarjeta (terminal externa) y transferencia.
     */
    public function conCuentasBancarias(): static
    {
        return $this->state(fn (): array => [
            'cuenta_tarjeta_id' => CuentaFinanciera::factory()->banco(),
            'cuenta_transferencia_id' => CuentaFinanciera::factory()->banco(),
        ]);
    }
}
