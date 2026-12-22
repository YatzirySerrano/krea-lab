<?php

namespace App\Enums;

/**
 * Claves de `tarifas_costeo`. Valores DECIMAL(18,6): centavos por unidad o porcentaje (10 = 10 %).
 * La depreciación por hora no es tarifa: se deriva de cada máquina ((costo − residual) / vida útil).
 */
enum ClaveTarifaCosteo: string
{
    case EnergiaKwh = 'energia_kwh';
    case ManoObraHora = 'mano_obra_hora';
    case IndirectosPorcentaje = 'indirectos_porcentaje';
    case IndirectosHora = 'indirectos_hora';
    case EmpaqueUnidad = 'empaque_unidad';
    case MermaPorcentaje = 'merma_porcentaje';
    case OtrosUnidad = 'otros_unidad';
    case ComisionPasarelaPorcentaje = 'comision_pasarela_porcentaje';
    case ComisionPasarelaFija = 'comision_pasarela_fija';
    case MultiploRedondeoPrecio = 'multiplo_redondeo_precio';

    public function etiqueta(): string
    {
        return match ($this) {
            self::EnergiaKwh => 'Energía eléctrica',
            self::ManoObraHora => 'Mano de obra',
            self::IndirectosPorcentaje => 'Indirectos (porcentaje)',
            self::IndirectosHora => 'Indirectos por hora de máquina',
            self::EmpaqueUnidad => 'Empaque genérico por unidad',
            self::MermaPorcentaje => 'Merma general de materiales',
            self::OtrosUnidad => 'Otros costos por unidad',
            self::ComisionPasarelaPorcentaje => 'Comisión de pasarela (porcentaje)',
            self::ComisionPasarelaFija => 'Comisión de pasarela fija por cobro',
            self::MultiploRedondeoPrecio => 'Múltiplo de redondeo del precio sugerido',
        };
    }

    public function unidad(): string
    {
        return match ($this) {
            self::EnergiaKwh => 'centavos por kWh',
            self::ManoObraHora => 'centavos por hora',
            self::IndirectosHora => 'centavos por hora de máquina',
            self::EmpaqueUnidad, self::OtrosUnidad => 'centavos por unidad',
            self::ComisionPasarelaFija => 'centavos por cobro',
            self::MultiploRedondeoPrecio => 'centavos',
            self::IndirectosPorcentaje, self::MermaPorcentaje, self::ComisionPasarelaPorcentaje => '%',
        };
    }

    public function esPorcentaje(): bool
    {
        return $this->unidad() === '%';
    }

    public function descripcion(): string
    {
        return match ($this) {
            self::EnergiaKwh => 'Se multiplica por la potencia nominal y el factor de uso de cada máquina.',
            self::ManoObraHora => 'Costo por hora de mano de obra directa (preparación y operación).',
            self::IndirectosPorcentaje => 'Porcentaje sobre material + máquina + mano de obra. Configúrelo en 0 si no aplica.',
            self::IndirectosHora => 'Opcional; se suma al porcentaje por cada hora de máquina.',
            self::EmpaqueUnidad => 'Opcional; solo aplica a recetas sin componentes de empaque.',
            self::MermaPorcentaje => 'Opcional; se aplica a los componentes que no declaran merma propia.',
            self::OtrosUnidad => 'Opcional; otros costos estándar por unidad producida.',
            self::ComisionPasarelaPorcentaje => 'Estimación para fijar precios; la comisión real se registra al conciliar.',
            self::ComisionPasarelaFija => 'Estimación por cobro; no forma parte del costo de producción.',
            self::MultiploRedondeoPrecio => 'El precio sugerido se redondea hacia arriba a este múltiplo (p. ej. 100 = un peso).',
        };
    }

    /**
     * @return list<array{valor: string, etiqueta: string, unidad: string, descripcion: string}>
     */
    public static function opciones(): array
    {
        return array_map(fn (self $caso): array => [
            'valor' => $caso->value,
            'etiqueta' => $caso->etiqueta(),
            'unidad' => $caso->unidad(),
            'descripcion' => $caso->descripcion(),
        ], self::cases());
    }
}
