<?php

namespace Database\Factories;

use App\Enums\EstadoProducto;
use App\Enums\TipoProducto;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Producto>
 */
class ProductoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nombre = 'Producto de prueba '.fake()->unique()->numberBetween(1, 99999);

        return [
            'nombre' => $nombre,
            'slug' => Str::slug($nombre),
            'tipo' => TipoProducto::Terminado,
            'estado' => EstadoProducto::Borrador,
        ];
    }

    public function publicado(): static
    {
        return $this->state(fn () => ['estado' => EstadoProducto::Publicado, 'publicado_en' => now()]);
    }
}
