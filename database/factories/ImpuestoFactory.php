<?php

namespace Database\Factories;

use App\Models\Impuesto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Impuesto de prueba. La tasa es un dato de prueba, no una afirmación fiscal.
 *
 * @extends Factory<Impuesto>
 */
class ImpuestoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Impuesto de prueba',
            'clave' => strtoupper(fake()->unique()->bothify('IMP-##')),
            'tipo' => 'traslado',
            'tasa' => '0.160000',
            'activo' => true,
        ];
    }
}
