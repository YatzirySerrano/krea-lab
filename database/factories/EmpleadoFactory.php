<?php

namespace Database\Factories;

use App\Enums\EstadoEmpleado;
use App\Models\Empleado;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Empleado>
 */
class EmpleadoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'numero_empleado' => 'EMP-'.fake()->unique()->numerify('######'),
            'nombres' => fake()->firstName(),
            'apellidos' => fake()->lastName().' '.fake()->lastName(),
            'correo_laboral' => fake()->unique()->safeEmail(),
            'telefono_laboral' => null,
            'fecha_ingreso' => '2026-01-15',
        ];
    }

    /**
     * Empleado dado de baja.
     */
    public function deBaja(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => EstadoEmpleado::Baja,
            'fecha_baja' => '2026-06-30',
            'motivo_baja' => 'Renuncia voluntaria',
        ]);
    }

    /**
     * Empleado con datos personales sensibles capturados (valores de prueba con formato válido).
     */
    public function conDatosSensibles(): static
    {
        return $this->state(fn (array $attributes) => [
            'curp' => 'GOMA850101HDFRRN09',
            'rfc' => 'GOMA850101XY9',
            'nss' => '12345678901',
            'fecha_nacimiento' => '1985-01-01',
            'domicilio' => 'Calle de prueba 123, Ciudad de México',
            'contacto_emergencia_nombre' => 'Contacto de prueba',
            'contacto_emergencia_telefono' => '5555555555',
            'contacto_emergencia_parentesco' => 'Hermana',
        ]);
    }
}
