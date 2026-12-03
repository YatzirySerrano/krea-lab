<?php

namespace Database\Factories;

use App\Enums\TipoArticuloInventario;
use App\Models\ArticuloInventario;
use App\Models\Producto;
use App\Models\VarianteProducto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VarianteProducto>
 */
class VarianteProductoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'producto_id' => Producto::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('PRD-####-??')),
            'precio_centavos' => 25000,
            'es_predeterminada' => true,
            'activo' => true,
        ];
    }

    public function conInventario(): static
    {
        return $this->state(fn () => [
            'articulo_inventario_id' => ArticuloInventario::factory()->state(['tipo' => TipoArticuloInventario::VarianteProducto]),
        ]);
    }
}
