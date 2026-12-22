import { CalendarDays, Clock, Settings2, Users } from '@lucide/vue';
import { index as asistenciaIndex } from '@/routes/admin/personal/asistencia';
import { index as ausenciasIndex } from '@/routes/admin/personal/ausencias';
import { index as catalogosIndex } from '@/routes/admin/personal/catalogos';
import { index as empleadosIndex } from '@/routes/admin/personal/empleados';
import type { GrupoNavegacion } from './tipos';

/** Grupo «Personal» del ERP. Solo pantallas que existen. */
export const grupoPersonal: GrupoNavegacion = {
    clave: 'personal',
    titulo: 'Personal',
    elementos: [
        {
            titulo: 'Empleados',
            href: empleadosIndex.url(),
            icono: Users,
            permiso: 'personal.empleados.consultar',
        },
        {
            titulo: 'Asistencia',
            href: asistenciaIndex.url(),
            icono: Clock,
            permiso: 'personal.asistencia.consultar',
        },
        {
            titulo: 'Ausencias',
            href: ausenciasIndex.url(),
            icono: CalendarDays,
            permiso: 'personal.ausencias.consultar',
        },
        {
            titulo: 'Catálogos de personal',
            href: catalogosIndex.url(),
            icono: Settings2,
            permiso: 'personal.catalogos.gestionar',
        },
    ],
};
