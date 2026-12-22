<?php

namespace Database\Factories;

use App\Models\ArticuloInventario;
use App\Models\LoteInventario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoteInventario>
 */
class LoteInventarioFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'articulo_inventario_id' => ArticuloInventario::factory()->state(['controla_lotes' => true]),
            'codigo' => strtoupper(fake()->unique()->bothify('L-####-??')),
        ];
    }
}
