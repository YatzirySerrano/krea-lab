<?php

namespace App\Enums;

use App\Enums\Concerns\MaquinaEstados;
use App\Enums\Concerns\OpcionesEnum;

/**
 * Estado del envío de un pedido de la tienda. `entregado` registra la entrega del pedido (reconoce la venta).
 */
enum EstadoEnvio: string
{
    use MaquinaEstados, OpcionesEnum;

    case Pendiente = 'pendiente';
    case EnPreparacion = 'en_preparacion';
    case Enviado = 'enviado';
    case ListoParaRecoger = 'listo_para_recoger';
    case Entregado = 'entregado';
    case Cancelado = 'cancelado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::EnPreparacion => 'En preparación',
            self::Enviado => 'Enviado',
            self::ListoParaRecoger => 'Listo para recoger',
            self::Entregado => 'Entregado',
            self::Cancelado => 'Cancelado',
        };
    }

    /**
     * @return list<self>
     */
    public function transicionesPermitidas(): array
    {
        return match ($this) {
            self::Pendiente => [self::EnPreparacion, self::Enviado, self::ListoParaRecoger, self::Entregado, self::Cancelado],
            self::EnPreparacion => [self::Enviado, self::ListoParaRecoger, self::Entregado, self::Cancelado],
            self::Enviado => [self::Entregado],
            self::ListoParaRecoger => [self::Entregado],
            self::Entregado => [],
            self::Cancelado => [],
        };
    }
}
