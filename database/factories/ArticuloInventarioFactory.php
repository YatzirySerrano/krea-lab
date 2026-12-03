<?php

namespace Database\Factories;

use App\Enums\TipoArticuloInventario;
use App\Models\ArticuloInventario;
use App\Models\UnidadMedida;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArticuloInventario>
 */
class ArticuloInventarioFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tipo' => TipoArticuloInventario::Material,
            'unidad_medida_id' => fn () => UnidadMedida::query()->where('clave', 'g')->value('id')
                ?? UnidadMedida::query()->create(['nombre' => 'Gramo', 'clave' => 'g', 'magnitud' => 'masa'])->id,
            'activo' => true,
        ];
    }

    public function conMinimo(string $minimo): static
    {
        return $this->state(fn () => ['stock_minimo' => $minimo]);
    }
}
