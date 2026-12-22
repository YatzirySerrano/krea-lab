import { FileMinus, Receipt, ShoppingBag, Users } from '@lucide/vue';
import { index as clientesIndex } from '@/routes/admin/comercial/clientes';
import { index as notasCreditoIndex } from '@/routes/admin/comercial/notas-credito';
import { index as pedidosIndex } from '@/routes/admin/comercial/pedidos';
import { index as ventasIndex } from '@/routes/admin/comercial/ventas';
import type { GrupoNavegacion } from './tipos';

/** Grupo «Comercial» del ERP. Solo pantallas que existen. */
export const grupoComercial: GrupoNavegacion = {
    clave: 'comercial',
    titulo: 'Comercial',
    elementos: [
        {
            titulo: 'Pedidos',
            href: pedidosIndex.url(),
            icono: ShoppingBag,
            permiso: 'comercial.pedidos.consultar',
        },
        {
            titulo: 'Ventas',
            href: ventasIndex.url(),
            icono: Receipt,
            permiso: 'comercial.ventas.consultar',
        },
        {
            titulo: 'Notas de crédito',
            href: notasCreditoIndex.url(),
            icono: FileMinus,
            permiso: 'comercial.notas_credito.consultar',
        },
        {
            titulo: 'Clientes',
            href: clientesIndex.url(),
            icono: Users,
            permiso: 'comercial.clientes.consultar',
        },
    ],
};
