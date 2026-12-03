<?php

namespace Database\Factories;

use App\Models\Almacen;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Almacen>
 */
class AlmacenFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Almacén '.fake()->unique()->city(),
            'clave' => strtoupper(fake()->unique()->bothify('ALM-##??')),
            'activo' => true,
        ];
    }
}
