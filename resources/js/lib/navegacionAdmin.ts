import type { LucideIcon } from '@lucide/vue';
import {
    Archive,
    Building2,
    LayoutDashboard,
    ScrollText,
    ShieldCheck,
    Users,
} from '@lucide/vue';
import { panel } from '@/routes/admin';
import { index as auditoriaIndex } from '@/routes/admin/auditoria';
import { edit as configuracionEdit } from '@/routes/admin/configuracion';
import { index as rolesIndex } from '@/routes/admin/roles';
import { index as usuariosIndex } from '@/routes/admin/usuarios';

export type ElementoNavegacion = {
    titulo: string;
    href: string;
    icono: LucideIcon;
    permiso: string;
};

export type GrupoNavegacion = {
    clave: string;
    titulo: string;
    elementos: ElementoNavegacion[];
};

/**
 * Navegación del ERP. Solo se listan pantallas que existen en la fase actual.
 * Para agregar un módulo, añade un grupo (o elementos a uno existente) en el
 * orden: Inicio, Comercial, Catálogo, Inventario, Compras, Producción,
 * Finanzas, Personal, Tienda en línea, Reportes, Seguridad y administración.
 * Los grupos sin elementos visibles para el usuario se ocultan.
 */
export const navegacionAdmin: GrupoNavegacion[] = [
    {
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
    },
    {
        clave: 'seguridad',
        titulo: 'Seguridad y administración',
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
                titulo: 'Datos de la empresa',
                href: configuracionEdit.url('empresa'),
                icono: Building2,
                permiso: 'configuracion.empresa.consultar',
            },
            {
                titulo: 'Retención de auditoría',
                href: configuracionEdit.url('auditoria'),
                icono: Archive,
                permiso: 'seguridad.auditoria.configurar_retencion',
            },
        ],
    },
];

/**
 * Devuelve solo los grupos con al menos un elemento permitido.
 */
export function filtrarNavegacion(
    grupos: readonly GrupoNavegacion[],
    puede: (permiso: string) => boolean,
): GrupoNavegacion[] {
    return grupos
        .map((grupo) => ({
            ...grupo,
            elementos: grupo.elementos.filter((elemento) =>
                puede(elemento.permiso),
            ),
        }))
        .filter((grupo) => grupo.elementos.length > 0);
}

/**
 * Elige el `href` activo: la coincidencia más específica (más larga) entre la
 * ruta actual y los elementos visibles, respetando límites de segmento.
 */
export function resolverHrefActivo(
    grupos: readonly GrupoNavegacion[],
    rutaActual: string,
): string | null {
    const ruta = rutaActual.replace(/\/+$/, '') || '/';
    let mejor: string | null = null;

    for (const grupo of grupos) {
        for (const { href } of grupo.elementos) {
            const coincide = ruta === href || ruta.startsWith(`${href}/`);

            if (coincide && (mejor === null || href.length > mejor.length)) {
                mejor = href;
            }
        }
    }

    return mejor;
}
