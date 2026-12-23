<?php

namespace App\Services\Pagos;

use App\Enums\EstadoCargoPasarela;
use Carbon\CarbonImmutable;

/**
 * Cargo tal como lo reporta la pasarela (docs/OPENPAY.md §9.1). Montos en centavos.
 */
final readonly class ResultadoCargo
{
    public function __construct(
        public string $idCargoPasarela,
        public ?string $ordenId,
        public EstadoCargoPasarela $estado,
        public int $montoCentavos,
        public string $moneda,
        public ?string $urlRedireccion3ds = null,
        public ?string $referenciaTienda = null,
        public ?string $urlCodigoBarras = null,
        public ?string $clabe = null,
        public ?string $convenioCie = null,
        public ?string $referenciaSpei = null,
        public ?string $banco = null,
        public ?CarbonImmutable $venceEn = null,
        public ?string $codigoError = null,
        public ?string $idPeticion = null,
        public ?string $mensajeError = null,
    ) {}

    /**
     * Datos de pago que se muestran al cliente (referencia de tienda o datos SPEI). Nunca incluye secretos.
     *
     * @return array<string, string>|null
     */
    public function referenciaPago(): ?array
    {
        $datos = array_filter([
            'referencia' => $this->referenciaTienda,
            'url_codigo_barras' => $this->urlCodigoBarras,
            'clabe' => $this->clabe,
            'convenio_cie' => $this->convenioCie,
            'referencia_spei' => $this->referenciaSpei,
            'banco' => $this->banco,
        ], fn (?string $valor): bool => $valor !== null && $valor !== '');

        return $datos === [] ? null : $datos;
    }
}
