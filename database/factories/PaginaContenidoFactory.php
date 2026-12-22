<?php

namespace Database\Factories;

use App\Enums\TipoPagina;
use App\Models\PaginaContenido;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Páginas en borrador. Para publicarlas usa `App\Actions\Contenido\PublicarPagina` (genera la instantánea).
 *
 * @extends Factory<PaginaContenido>
 */
class PaginaContenidoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $titulo = 'Página de prueba '.fake()->unique()->numberBetween(1, 99999);

        return [
            'slug' => Str::slug($titulo),
            'titulo' => $titulo,
            'tipo' => TipoPagina::Institucional,
            'estado' => 'borrador',
            'indexable' => true,
        ];
    }

    public function servicio(): static
    {
        return $this->state(fn () => ['tipo' => TipoPagina::Servicio]);
    }

    public function legal(): static
    {
        return $this->state(fn () => ['tipo' => TipoPagina::Legal, 'requiere_aprobacion_legal' => true]);
    }

    public function inicio(): static
    {
        return $this->state(fn () => ['tipo' => TipoPagina::Inicio, 'slug' => 'inicio', 'titulo' => 'Inicio']);
    }
}
