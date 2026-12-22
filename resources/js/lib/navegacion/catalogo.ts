import { FolderTree, Package, Rows3, SlidersHorizontal } from '@lucide/vue';
import { index as atributosIndex } from '@/routes/admin/catalogo/atributos';
import { index as categoriasProductosIndex } from '@/routes/admin/catalogo/categorias';
import { index as coleccionesIndex } from '@/routes/admin/catalogo/colecciones';
import { index as productosIndex } from '@/routes/admin/catalogo/productos';
import type { GrupoNavegacion } from './tipos';

/** Grupo «Catálogo» del ERP. Solo pantallas que existen. */
export const grupoCatalogo: GrupoNavegacion = {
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
};
