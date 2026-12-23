import { FileText, ShieldCheck, SlidersHorizontal, Undo2 } from '@lucide/vue';
import { index as cotizacionesIndex } from '@/routes/admin/comercial/cotizaciones';
import { index as devolucionesIndex } from '@/routes/admin/posventa/devoluciones';
import { index as garantiasIndex } from '@/routes/admin/posventa/garantias';
import { edit as politicasEdit } from '@/routes/admin/posventa/politicas';
import type { ElementoNavegacion } from './tipos';

/** Posventa y cotizaciones a clientes: se agregan al grupo «Comercial». Solo pantallas que existen. */
export const elementosPosventa: ElementoNavegacion[] = [
    {
        titulo: 'Cotizaciones',
        href: cotizacionesIndex.url(),
        icono: FileText,
        permiso: 'comercial.cotizaciones.consultar',
    },
    {
        titulo: 'Devoluciones',
        href: devolucionesIndex.url(),
        icono: Undo2,
        permiso: 'posventa.devoluciones.consultar',
    },
    {
        titulo: 'Garantías',
        href: garantiasIndex.url(),
        icono: ShieldCheck,
        permiso: 'posventa.garantias.consultar',
    },
    {
        titulo: 'Políticas de posventa',
        href: politicasEdit.url(),
        icono: SlidersHorizontal,
        permiso: 'posventa.politicas.configurar',
    },
];
