<?php

namespace Database\Factories;

use App\Models\Coleccion;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Coleccion>
 */
class ColeccionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nombre = 'Colección '.fake()->unique()->word();

        return ['nombre' => $nombre, 'slug' => Str::slug($nombre), 'visible' => true];
    }
}
