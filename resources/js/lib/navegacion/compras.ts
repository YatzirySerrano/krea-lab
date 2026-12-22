import { ClipboardList, Truck } from '@lucide/vue';
import { index as ordenesCompraIndex } from '@/routes/admin/compras/ordenes';
import { index as proveedoresIndex } from '@/routes/admin/compras/proveedores';
import type { GrupoNavegacion } from './tipos';

/** Grupo «Compras» del ERP. Solo pantallas que existen. */
export const grupoCompras: GrupoNavegacion = {
    clave: 'compras',
    titulo: 'Compras',
    elementos: [
        {
            titulo: 'Órdenes de compra',
            href: ordenesCompraIndex.url(),
            icono: ClipboardList,
            permiso: 'compras.ordenes.consultar',
        },
        {
            titulo: 'Proveedores',
            href: proveedoresIndex.url(),
            icono: Truck,
            permiso: 'compras.proveedores.consultar',
        },
    ],
};
