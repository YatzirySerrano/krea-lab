<?php

namespace App\Services\Comercial;

use App\Enums\AlcancePromocion;
use App\Enums\CanalPedido;
use App\Enums\TipoDescuentoPromocion;
use Carbon\CarbonImmutable;

/**
 * Promoción ya cargada (con sus objetivos y los usos restantes calculados por `CargadorPromociones`) para que el
 * motor sea puro. `porcentaje` es texto decimal de 0 a 100 (p. ej. "15.0000"). Límites `null` = sin límite.
 */
final readonly class PromocionEvaluable
{
    /**
     * @param  list<int>  $objetivoIds  Productos, categorías o colecciones según el alcance.
     * @param  list<CanalPedido>  $canales
     */
    public function __construct(
        public int $id,
        public string $nombre,
        public TipoDescuentoPromocion $tipoDescuento,
        public AlcancePromocion $alcance,
        public CarbonImmutable $iniciaEn,
        public array $canales,
        public ?string $porcentaje = null,
        public ?int $montoCentavos = null,
        public array $objetivoIds = [],
        public int $minimoCompraCentavos = 0,
        public ?CarbonImmutable $terminaEn = null,
        public bool $acumulable = false,
        public int $prioridad = 0,
        public bool $requiereCupon = false,
        public ?int $cuponId = null,
        public ?string $codigoCupon = null,
        public ?int $usosRestantes = null,
        public bool $limitaPorCliente = false,
        public ?int $usosRestantesCliente = null,
    ) {}
}
