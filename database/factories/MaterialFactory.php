<?php

namespace Database\Factories;

use App\Models\ArticuloInventario;
use App\Models\Material;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Material>
 */
class MaterialFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'articulo_inventario_id' => ArticuloInventario::factory(),
            'nombre' => 'Material de prueba '.fake()->unique()->numberBetween(1, 99999),
            'sku' => strtoupper(fake()->unique()->bothify('MAT-####-??')),
        ];
    }
}
