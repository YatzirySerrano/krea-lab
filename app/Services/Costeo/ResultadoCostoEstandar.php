<?php

namespace App\Services\Costeo;

/**
 * Resultado del costo estándar estimado de una versión de receta para una cantidad.
 *
 * Es una instantánea serializable (`toArray()`): el bloque de producción la congelará en la OP al planificar
 * y nunca la recalculará con tarifas nuevas (PRODUCTION.md §6). Importes intermedios en centavos como cadenas
 * decimales (escala 8); totales por componente de costo en centavos enteros (half-up). Si `completo` es falso,
 * `totales` y `costoUnitarioCentavos` son null y `faltantes` explica qué configurar: nunca se calcula con ceros.
 *
 * @phpstan-type Totales array{materiales: int, insumos: int, empaque: int, maquina: int, mano_obra: int, indirectos: int, otros: int, total: int, capitalizable: int, no_capitalizable: int}
 */
final readonly class ResultadoCostoEstandar
{
    /**
     * @param  list<string>  $faltantes
     * @param  list<array<string, mixed>>  $componentes
     * @param  list<array<string, mixed>>  $operaciones
     * @param  array<string, array{id: int, valor: string, vigente_desde: string}>  $tarifas
     * @param  array<string, string>  $importesSinRedondear
     * @param  Totales|null  $totales
     */
    public function __construct(
        public int $versionRecetaId,
        public string $cantidad,
        public string $calculadoEn,
        public string $tarifasVigentesEn,
        public bool $completo,
        public array $faltantes,
        public array $componentes,
        public array $operaciones,
        public array $tarifas,
        public array $importesSinRedondear,
        public string $mermaIncluidaCentavos,
        public ?array $totales,
        public ?string $costoUnitarioCentavos,
    ) {}

    public function totalCentavos(): ?int
    {
        return $this->totales['total'] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'version_receta_id' => $this->versionRecetaId,
            'cantidad' => $this->cantidad,
            'calculado_en' => $this->calculadoEn,
            'tarifas_vigentes_en' => $this->tarifasVigentesEn,
            'completo' => $this->completo,
            'faltantes' => $this->faltantes,
            'componentes' => $this->componentes,
            'operaciones' => $this->operaciones,
            'tarifas' => $this->tarifas,
            'importes_sin_redondear' => $this->importesSinRedondear,
            'merma_incluida_centavos' => $this->mermaIncluidaCentavos,
            'totales' => $this->totales,
            'costo_unitario_centavos' => $this->costoUnitarioCentavos,
        ];
    }
}
