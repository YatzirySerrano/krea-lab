<?php

namespace App\Enums;

use App\Enums\Concerns\OpcionesEnum;

/**
 * Tipo de pago (FINANCIAL_RULES §2.3).
 */
enum TipoPago: string
{
    use OpcionesEnum;

    case CobroCliente = 'cobro_cliente';
    case PagoProveedor = 'pago_proveedor';
    case Financiamiento = 'financiamiento';
    case AportacionCapital = 'aportacion_capital';
    case RetiroCapital = 'retiro_capital';
    case ReembolsoCliente = 'reembolso_cliente';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::CobroCliente => 'Cobro a cliente',
            self::PagoProveedor => 'Pago a proveedor',
            self::Financiamiento => 'Financiamiento',
            self::AportacionCapital => 'Aportación de capital',
            self::RetiroCapital => 'Retiro de capital',
            self::ReembolsoCliente => 'Reembolso a cliente',
            self::Otro => 'Otro',
        };
    }

    /**
     * Solo cobros a clientes y pagos a proveedores pueden quedar con saldo no aplicado (§2.3).
     */
    public function admiteSaldoNoAplicado(): bool
    {
        return in_array($this, [self::CobroCliente, self::PagoProveedor], true);
    }

    /**
     * Dirección obligatoria del tipo; `null` si admite ambas (financiamiento recibido o abonado).
     */
    public function direccionPermitida(): ?DireccionPago
    {
        return match ($this) {
            self::CobroCliente, self::AportacionCapital => DireccionPago::Entrada,
            self::PagoProveedor, self::RetiroCapital, self::ReembolsoCliente => DireccionPago::Salida,
            self::Financiamiento, self::Otro => null,
        };
    }
}
