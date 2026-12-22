import { LayoutDashboard } from '@lucide/vue';
import { panel } from '@/routes/admin';
import type { GrupoNavegacion } from './tipos';

/** Grupo «Inicio» del ERP. Solo pantallas que existen. */
export const grupoInicio: GrupoNavegacion = {
    clave: 'inicio',
    titulo: 'Inicio',
    elementos: [
        {
            titulo: 'Panel',
            href: panel.url(),
            icono: LayoutDashboard,
            permiso: 'erp.acceder',
        },
    ],
};
