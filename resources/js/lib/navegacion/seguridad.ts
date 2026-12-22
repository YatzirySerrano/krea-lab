import { Archive, ScrollText, ShieldCheck, Users } from '@lucide/vue';
import { edit as configuracionEdit } from '@/routes/admin/configuracion';
import { index as auditoriaIndex } from '@/routes/admin/auditoria';
import { index as rolesIndex } from '@/routes/admin/roles';
import { index as usuariosIndex } from '@/routes/admin/usuarios';
import type { GrupoNavegacion } from './tipos';

/** Grupo «Seguridad» del ERP. Solo pantallas que existen. */
export const grupoSeguridad: GrupoNavegacion = {
    clave: 'seguridad',
    titulo: 'Seguridad',
    elementos: [
        {
            titulo: 'Usuarios',
            href: usuariosIndex.url(),
            icono: Users,
            permiso: 'seguridad.usuarios.consultar',
        },
        {
            titulo: 'Roles',
            href: rolesIndex.url(),
            icono: ShieldCheck,
            permiso: 'seguridad.roles.consultar',
        },
        {
            titulo: 'Auditoría',
            href: auditoriaIndex.url(),
            icono: ScrollText,
            permiso: 'seguridad.auditoria.consultar',
        },
        {
            titulo: 'Retención de auditoría',
            href: configuracionEdit.url('auditoria'),
            icono: Archive,
            permiso: 'seguridad.auditoria.configurar_retencion',
        },
    ],
};
