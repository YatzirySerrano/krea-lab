<?php

namespace Database\Factories;

use App\Enums\AlcancePromocion;
use App\Enums\TipoDescuentoPromocion;
use App\Models\Promocion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Promociones de prueba (importes ilustrativos).
 *
 * @extends Factory<Promocion>
 */
class PromocionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Promoción '.fake()->unique()->numberBetween(1, 99999),
            'tipo_descuento' => TipoDescuentoPromocion::Porcentaje,
            'porcentaje' => '10.0000',
            'monto_centavos' => null,
            'alcance' => AlcancePromocion::Pedido,
            'minimo_compra_centavos' => 0,
            'inicia_en' => now()->subDay(),
            'termina_en' => null,
            'acumulable' => false,
            'prioridad' => 0,
            'canal_tienda_en_linea' => true,
            'canal_punto_venta' => true,
            'requiere_cupon' => false,
            'activa' => true,
        ];
    }

    public function montoFijo(int $centavos): static
    {
        return $this->state(fn (): array => ['tipo_descuento' => TipoDescuentoPromocion::MontoFijo, 'porcentaje' => null, 'monto_centavos' => $centavos]);
    }

    public function conCupon(): static
    {
        return $this->state(fn (): array => ['requiere_cupon' => true]);
    }
}
