<?php

namespace Database\Factories;

use App\Models\EscenaProceso;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EscenaProceso>
 */
class EscenaProcesoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'palabra' => fake()->word(),
            'frase' => fake()->sentence(),
            'orden' => 0,
            'visible' => true,
        ];
    }
}
