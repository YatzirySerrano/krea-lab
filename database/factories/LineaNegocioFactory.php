<?php

namespace Database\Factories;

use App\Models\LineaNegocio;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LineaNegocio>
 */
class LineaNegocioFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $titulo = 'Línea '.fake()->unique()->numberBetween(1, 99999);

        return [
            'titulo' => $titulo,
            'slug' => Str::slug($titulo),
            'resumen' => 'Resumen pendiente de redacción.',
            'orden' => 0,
            'visible' => true,
            'disponible' => false,
            'publicada' => false,
        ];
    }

    public function publica(): static
    {
        return $this->state(fn () => ['publicada' => true, 'visible' => true, 'disponible' => true]);
    }
}
