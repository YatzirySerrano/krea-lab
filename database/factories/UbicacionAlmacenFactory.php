<?php

namespace Database\Factories;

use App\Enums\TipoUbicacionAlmacen;
use App\Models\Almacen;
use App\Models\UbicacionAlmacen;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UbicacionAlmacen>
 */
class UbicacionAlmacenFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'almacen_id' => Almacen::factory(),
            'codigo' => strtoupper(fake()->unique()->bothify('E##-N#')),
            'nombre' => 'Ubicación de prueba '.fake()->unique()->numberBetween(1, 99999),
            'tipo' => TipoUbicacionAlmacen::Estante,
            'activo' => true,
        ];
    }

    public function inactiva(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }
}
