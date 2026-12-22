import {
    Boxes,
    ClipboardList,
    History,
    PackageSearch,
    Tags,
    Warehouse,
} from '@lucide/vue';
import { index as almacenesIndex } from '@/routes/admin/inventario/almacenes';
import { index as conteosIndex } from '@/routes/admin/inventario/conteos';
import { index as existenciasIndex } from '@/routes/admin/inventario/existencias';
import { index as lotesIndex } from '@/routes/admin/inventario/lotes';
import { index as materialesIndex } from '@/routes/admin/inventario/materiales';
import { index as movimientosIndex } from '@/routes/admin/inventario/movimientos';
import type { GrupoNavegacion } from './tipos';

/** Grupo «Inventario» del ERP. Solo pantallas que existen. */
export const grupoInventario: GrupoNavegacion = {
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
            titulo: 'Lotes',
            href: lotesIndex.url(),
            icono: Tags,
            permiso: 'inventario.existencias.consultar',
        },
        {
            titulo: 'Conteos físicos',
            href: conteosIndex.url(),
            icono: ClipboardList,
            permiso: 'inventario.conteos.consultar',
        },
        {
            titulo: 'Almacenes',
            href: almacenesIndex.url(),
            icono: Warehouse,
            permiso: 'inventario.almacenes.gestionar',
        },
    ],
};
