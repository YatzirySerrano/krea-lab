<?php

namespace Database\Factories;

use App\Enums\TipoAtributo;
use App\Models\Atributo;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Atributo>
 */
class AtributoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nombre = 'Atributo '.fake()->unique()->word();

        return ['nombre' => $nombre, 'slug' => Str::slug($nombre), 'tipo' => TipoAtributo::Seleccion];
    }
}
