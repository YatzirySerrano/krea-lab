<?php

namespace Database\Factories;

use App\Models\Cupon;
use App\Models\Promocion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cupon>
 */
class CuponFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'promocion_id' => Promocion::factory()->conCupon(),
            'codigo' => 'CUPON'.fake()->unique()->numberBetween(1, 999999),
            'limite_usos' => null,
            'limite_usos_por_cliente' => null,
            'activo' => true,
        ];
    }
}
