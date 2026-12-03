import type { LucideIcon } from '@lucide/vue';
import {
    Archive,
    Boxes,
    Building2,
    ClipboardList,
    FolderTree,
    Hash,
    History,
    LayoutDashboard,
    Package,
    PackageSearch,
    Percent,
    Rows3,
    Ruler,
    ScrollText,
    Shapes,
    ShieldCheck,
    SlidersHorizontal,
    Truck,
    Users,
    Warehouse,
} from '@lucide/vue';
import { panel } from '@/routes/admin';
import { index as auditoriaIndex } from '@/routes/admin/auditoria';
import { index as atributosIndex } from '@/routes/admin/catalogo/atributos';
import { index as categoriasProductosIndex } from '@/routes/admin/catalogo/categorias';
import { index as coleccionesIndex } from '@/routes/admin/catalogo/colecciones';
import { index as productosIndex } from '@/routes/admin/catalogo/productos';
import { index as ordenesCompraIndex } from '@/routes/admin/compras/ordenes';
import { index as proveedoresIndex } from '@/routes/admin/compras/proveedores';
import { edit as configuracionEdit } from '@/routes/admin/configuracion';
import { index as categoriasMaterialesIndex } from '@/routes/admin/configuracion/categorias';
import { index as foliosIndex } from '@/routes/admin/configuracion/folios';
import { index as impuestosIndex } from '@/routes/admin/configuracion/impuestos';
import { index as unidadesIndex } from '@/routes/admin/configuracion/unidades';
import { index as almacenesIndex } from '@/routes/admin/inventario/almacenes';
import { index as existenciasIndex } from '@/routes/admin/inventario/existencias';
import { index as materialesIndex } from '@/routes/admin/inventario/materiales';
import { index as movimientosIndex } from '@/routes/admin/inventario/movimientos';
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
        clave: 'catalogo',
        titulo: 'Catálogo',
        elementos: [
            {
                titulo: 'Productos',
                href: productosIndex.url(),
                icono: Package,
                permiso: 'catalogo.productos.consultar',
            },
            {
                titulo: 'Categorías',
                href: categoriasProductosIndex.url(),
                icono: FolderTree,
                permiso: 'catalogo.categorias.gestionar',
            },
            {
                titulo: 'Colecciones',
                href: coleccionesIndex.url(),
                icono: Rows3,
                permiso: 'catalogo.colecciones.gestionar',
            },
            {
                titulo: 'Atributos',
                href: atributosIndex.url(),
                icono: SlidersHorizontal,
                permiso: 'catalogo.atributos.gestionar',
            },
        ],
    },
    {
        clave: 'inventario',
        titulo: 'Inventario',
        elementos: [
            {
                titulo: 'Existencias',
                href: existenciasIndex.url(),
                icono: PackageSearch,
                permiso: 'inventario.existencias.consultar',
            },
            {
                titulo: 'Materiales',
                href: materialesIndex.url(),
                icono: Boxes,
                permiso: 'inventario.materiales.consultar',
            },
            {
                titulo: 'Movimientos',
                href: movimientosIndex.url(),
                icono: History,
                permiso: 'inventario.existencias.consultar',
            },
            {
                titulo: 'Almacenes',
                href: almacenesIndex.url(),
                icono: Warehouse,
                permiso: 'inventario.almacenes.gestionar',
            },
        ],
    },
    {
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
            {
                titulo: 'Unidades de medida',
                href: unidadesIndex.url(),
                icono: Ruler,
                permiso: 'configuracion.catalogos.gestionar',
            },
            {
                titulo: 'Impuestos',
                href: impuestosIndex.url(),
                icono: Percent,
                permiso: 'configuracion.catalogos.gestionar',
            },
            {
                titulo: 'Categorías de materiales',
                href: categoriasMaterialesIndex.url(),
                icono: Shapes,
                permiso: 'configuracion.catalogos.gestionar',
            },
            {
                titulo: 'Series de folios',
                href: foliosIndex.url(),
                icono: Hash,
                permiso: 'configuracion.folios.gestionar',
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
