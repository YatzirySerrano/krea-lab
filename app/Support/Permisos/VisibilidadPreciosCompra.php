<?php

namespace App\Support\Permisos;

use App\Models\User;

/**
 * Reglas de visibilidad de precios de adquisición (separadas de la valoración de inventario y de los costos
 * de producto).
 *
 * - Precios de órdenes de compra (líneas, totales) y costo de referencia del proveedor: quien tiene
 *   `compras.precios.consultar` o prepara órdenes (`compras.ordenes.gestionar`).
 * - Historial de costos reales de compra (comparativo entre recepciones): `compras.precios.consultar` o
 *   `inventario.costos.consultar`.
 */
final class VisibilidadPreciosCompra
{
    public const string PERMISO = 'compras.precios.consultar';

    public static function preciosOrden(?User $usuario): bool
    {
        return $usuario !== null && ($usuario->can(self::PERMISO) || $usuario->can('compras.ordenes.gestionar'));
    }

    public static function historialCostos(?User $usuario): bool
    {
        return $usuario !== null && ($usuario->can(self::PERMISO) || $usuario->can('inventario.costos.consultar'));
    }
}
