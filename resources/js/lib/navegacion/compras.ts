import {
    ClipboardList,
    FileSpreadsheet,
    ListChecks,
    PackageCheck,
    Truck,
} from '@lucide/vue';
import { index as cotizacionesIndex } from '@/routes/admin/compras/cotizaciones';
import { index as ordenesCompraIndex } from '@/routes/admin/compras/ordenes';
import { index as proveedoresIndex } from '@/routes/admin/compras/proveedores';
import { index as recepcionesIndex } from '@/routes/admin/compras/recepciones';
import { index as solicitudesIndex } from '@/routes/admin/compras/solicitudes';
import type { GrupoNavegacion } from './tipos';

/** Grupo «Compras» del ERP. Solo pantallas que existen. */
export const grupoCompras: GrupoNavegacion = {
    clave: 'compras',
    titulo: 'Compras',
    elementos: [
        {
            titulo: 'Solicitudes',
            href: solicitudesIndex.url(),
            icono: ListChecks,
            permiso: 'compras.solicitudes.consultar',
        },
        {
            titulo: 'Cotizaciones',
            href: cotizacionesIndex.url(),
            icono: FileSpreadsheet,
            permiso: 'compras.cotizaciones.consultar',
        },
        {
            titulo: 'Órdenes de compra',
            href: ordenesCompraIndex.url(),
            icono: ClipboardList,
            permiso: 'compras.ordenes.consultar',
        },
        {
            titulo: 'Recepciones',
            href: recepcionesIndex.url(),
            icono: PackageCheck,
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
