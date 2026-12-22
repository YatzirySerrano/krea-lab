<?php

namespace Database\Factories;

use App\Enums\TipoCuentaFinanciera;
use App\Models\CuentaFinanciera;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CuentaFinanciera>
 */
class CuentaFinancieraFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Cuenta '.fake()->unique()->numberBetween(1, 99999),
            'tipo' => TipoCuentaFinanciera::Banco,
            'moneda' => 'MXN',
            'saldo_inicial_centavos' => 0,
            'fecha_saldo_inicial' => '2026-01-01',
            'activa' => true,
        ];
    }

    public function caja(): static
    {
        return $this->state(fn () => ['nombre' => 'Caja', 'tipo' => TipoCuentaFinanciera::Caja]);
    }

    public function banco(): static
    {
        return $this->state(fn () => ['nombre' => 'Banco', 'tipo' => TipoCuentaFinanciera::Banco]);
    }

    public function pasarela(): static
    {
        return $this->state(fn () => ['nombre' => 'Openpay', 'tipo' => TipoCuentaFinanciera::Pasarela]);
    }
}
