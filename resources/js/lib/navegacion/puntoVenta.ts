import {
    BadgePercent,
    ChartColumn,
    ShoppingCart,
    Store,
    Wallet,
} from '@lucide/vue';
import { mostrador, reporte } from '@/routes/admin/punto-venta';
import { index as cajasIndex } from '@/routes/admin/punto-venta/cajas';
import { index as promocionesIndex } from '@/routes/admin/punto-venta/promociones';
import { index as sesionesIndex } from '@/routes/admin/punto-venta/sesiones';
import type { ElementoNavegacion } from './tipos';

/**
 * Punto de venta: se agregan al grupo «Comercial». Solo pantallas que existen.
 * `permiso` admite uno solo: quien consulta cortes sin operar caja llega a las sesiones desde el reporte.
 */
export const elementosPuntoVenta: ElementoNavegacion[] = [
    {
        titulo: 'Mostrador',
        href: mostrador.url(),
        icono: ShoppingCart,
        permiso: 'punto_venta.vender',
    },
    {
        titulo: 'Sesiones de caja',
        href: sesionesIndex.url(),
        icono: Wallet,
        permiso: [
            'punto_venta.sesiones.operar',
            'punto_venta.cortes.consultar',
        ],
    },
    {
        titulo: 'Reporte de mostrador',
        href: reporte.url(),
        icono: ChartColumn,
        permiso: 'punto_venta.cortes.consultar',
    },
    {
        titulo: 'Cajas',
        href: cajasIndex.url(),
        icono: Store,
        permiso: 'punto_venta.cajas.administrar',
    },
    {
        titulo: 'Promociones',
        href: promocionesIndex.url(),
        icono: BadgePercent,
        permiso: 'punto_venta.promociones.gestionar',
    },
];
