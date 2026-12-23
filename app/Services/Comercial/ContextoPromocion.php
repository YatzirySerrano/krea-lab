<?php

namespace App\Services\Comercial;

use App\Enums\CanalPedido;
use Carbon\CarbonImmutable;

/**
 * Entrada del motor de promociones: canal, instante (UTC), líneas, promociones candidatas y cliente (null =
 * público en general).
 */
final readonly class ContextoPromocion
{
    /**
     * @param  list<LineaPromocion>  $lineas
     * @param  list<PromocionEvaluable>  $promociones
     */
    public function __construct(
        public CanalPedido $canal,
        public CarbonImmutable $instante,
        public array $lineas,
        public array $promociones,
        public ?int $clienteId = null,
    ) {}

    public function totalCentavos(): int
    {
        return array_sum(array_map(fn (LineaPromocion $linea): int => $linea->importeCentavos, $this->lineas));
    }
}
