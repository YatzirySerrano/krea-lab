<?php

namespace App\Services\Pagos;

/**
 * Contrato de la pasarela de pagos (docs/OPENPAY.md §9.1). Montos siempre en centavos; la conversión a la unidad
 * de la pasarela existe solo dentro del adaptador. `obtenerCargo` es la fuente de verdad: ningún pago se confirma
 * por una redirección ni por el cuerpo de un webhook.
 */
interface PasarelaPagos
{
    /**
     * @throws ErrorPasarela
     */
    public function crearCargoTarjeta(SolicitudCargoTarjeta $solicitud): ResultadoCargo;

    /**
     * @throws ErrorPasarela
     */
    public function crearCargoTienda(SolicitudCargoReferencia $solicitud): ResultadoCargo;

    /**
     * @throws ErrorPasarela
     */
    public function crearCargoSpei(SolicitudCargoReferencia $solicitud): ResultadoCargo;

    /**
     * @throws ErrorPasarela
     */
    public function obtenerCargo(string $idCargoPasarela): ResultadoCargo;

    /**
     * Recuperación tras timeout o error de red: busca el cargo por `order_id`.
     *
     * @throws ErrorPasarela
     */
    public function buscarCargoPorOrden(string $ordenId): ?ResultadoCargo;

    /**
     * @throws ErrorPasarela
     */
    public function capturarCargo(string $idCargoPasarela, ?int $montoCentavos = null): ResultadoCargo;

    /**
     * @throws ErrorPasarela
     */
    public function reembolsarCargo(string $idCargoPasarela, ?int $montoCentavos, string $motivo): ResultadoReembolso;

    /**
     * Pasarela con la que se registran los intentos (`intentos_pago.pasarela`).
     */
    public function nombre(): string;

    /**
     * Si la pasarela tiene lo necesario para cobrar (credenciales en Openpay; siempre en el simulador).
     */
    public function disponible(): bool;
}
