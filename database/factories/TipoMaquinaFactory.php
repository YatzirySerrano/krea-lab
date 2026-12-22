<?php

namespace Database\Factories;

use App\Models\TipoMaquina;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TipoMaquina>
 */
class TipoMaquinaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $numero = fake()->unique()->numberBetween(1, 99999);

        return [
            'clave' => "tipo_prueba_{$numero}",
            'nombre' => "Tipo de prueba {$numero}",
            'activo' => true,
        ];
    }
}
