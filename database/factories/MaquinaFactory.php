<?php

namespace Database\Factories;

use App\Enums\EstadoMaquina;
use App\Models\Maquina;
use App\Models\TipoMaquina;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Maquina>
 */
class MaquinaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'codigo' => strtoupper(fake()->unique()->bothify('MAQ-####')),
            'nombre' => 'Máquina de prueba '.fake()->unique()->numberBetween(1, 99999),
            'tipo_maquina_id' => TipoMaquina::factory(),
            'estado' => EstadoMaquina::Operativa,
            'horometro_inicial_horas' => '0',
            'horometro_horas' => '0',
            'factor_uso_potencia' => '1',
        ];
    }

    /**
     * Datos de costeo del ejemplo ilustrativo de PRODUCTION.md §5.2 (no son valores reales).
     */
    public function conDatosDeCosteo(): static
    {
        return $this->state(fn () => [
            'costo_adquisicion_centavos' => 1_500_000,
            'valor_residual_centavos' => 150_000,
            'vida_util_horas' => '5000',
            'potencia_watts' => '120',
            'factor_uso_potencia' => '0.8',
            'costo_operativo_centavos_por_hora' => '40',
        ]);
    }

    public function enEstado(EstadoMaquina $estado): static
    {
        return $this->state(fn () => ['estado' => $estado]);
    }
}
