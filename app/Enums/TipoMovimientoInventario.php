<?php

namespace App\Enums;

/**
 * Tipos de movimiento. El signo de la cantidad lo determina `esEntrada()`.
 */
enum TipoMovimientoInventario: string
{
    case InventarioInicial = 'inventario_inicial';
    case EntradaCompra = 'entrada_compra';
    case AjustePositivo = 'ajuste_positivo';
    case AjusteNegativo = 'ajuste_negativo';
    case Merma = 'merma';
    case ProductoDanado = 'producto_danado';
    case TransferenciaSalida = 'transferencia_salida';
    case TransferenciaEntrada = 'transferencia_entrada';
    case SalidaVenta = 'salida_venta';
    case DevolucionCliente = 'devolucion_cliente';
    case DevolucionProveedor = 'devolucion_proveedor';
    case ConsumoProduccion = 'consumo_produccion';
    case EntradaProduccion = 'entrada_produccion';

    public function etiqueta(): string
    {
        return match ($this) {
            self::InventarioInicial => 'Inventario inicial',
            self::EntradaCompra => 'Entrada por compra',
            self::AjustePositivo => 'Ajuste positivo',
            self::AjusteNegativo => 'Ajuste negativo',
            self::Merma => 'Merma',
            self::ProductoDanado => 'Producto dañado',
            self::TransferenciaSalida => 'Transferencia (salida)',
            self::TransferenciaEntrada => 'Transferencia (entrada)',
            self::SalidaVenta => 'Salida por venta',
            self::DevolucionCliente => 'Devolución de cliente',
            self::DevolucionProveedor => 'Devolución a proveedor',
            self::ConsumoProduccion => 'Consumo en producción',
            self::EntradaProduccion => 'Entrada de producción',
        };
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    public static function opciones(): array
    {
        return array_map(fn (self $caso): array => ['valor' => $caso->value, 'etiqueta' => $caso->etiqueta()], self::cases());
    }

    public function esEntrada(): bool
    {
        return in_array($this, [
            self::InventarioInicial, self::EntradaCompra, self::AjustePositivo, self::TransferenciaEntrada,
            self::DevolucionCliente, self::EntradaProduccion,
        ], true);
    }

    /**
     * Salidas comerciales u operativas que solo pueden usar lo no reservado (o las reservas de su propio pedido u
     * orden de producción). Las bajas físicas (ajuste negativo, merma, producto dañado) reflejan algo que ya ocurrió
     * y no se bloquean por reservas.
     */
    public function respetaReservas(): bool
    {
        return in_array($this, [self::SalidaVenta, self::TransferenciaSalida, self::ConsumoProduccion, self::DevolucionProveedor], true);
    }

    /**
     * Las entradas con costo de adquisición recalculan el costo promedio ponderado.
     */
    public function recalculaCostoPromedio(): bool
    {
        return in_array($this, [self::InventarioInicial, self::EntradaCompra, self::EntradaProduccion], true);
    }

    /**
     * Tipos que un usuario puede registrar manualmente como ajuste.
     *
     * @return list<self>
     */
    public static function ajustesManuales(): array
    {
        return [self::InventarioInicial, self::AjustePositivo, self::AjusteNegativo, self::Merma, self::ProductoDanado];
    }
}
