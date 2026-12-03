<?php

namespace Database\Factories;

use App\Enums\EstadoOrdenCompra;
use App\Models\Almacen;
use App\Models\OrdenCompra;
use App\Models\Proveedor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrdenCompra>
 */
class OrdenCompraFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'folio' => strtoupper(fake()->unique()->bothify('OC-T####')),
            'proveedor_id' => Proveedor::factory(),
            'almacen_id' => Almacen::factory(),
            'estado' => EstadoOrdenCompra::Borrador,
            'fecha_emision' => now()->toDateString(),
        ];
    }
}
