<?php

namespace Database\Factories;

use App\Models\PreguntaFrecuente;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PreguntaFrecuente>
 */
class PreguntaFrecuenteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pregunta' => fake()->sentence().'?',
            'respuesta' => fake()->paragraph(),
            'categoria' => null,
            'orden' => 0,
            'publicada' => true,
        ];
    }
}
