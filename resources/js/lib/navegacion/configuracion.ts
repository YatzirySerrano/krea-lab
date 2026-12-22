import { Building2, Hash, Percent, Ruler, Shapes } from '@lucide/vue';
import { edit as configuracionEdit } from '@/routes/admin/configuracion';
import { index as categoriasMaterialesIndex } from '@/routes/admin/configuracion/categorias';
import { index as foliosIndex } from '@/routes/admin/configuracion/folios';
import { index as impuestosIndex } from '@/routes/admin/configuracion/impuestos';
import { index as unidadesIndex } from '@/routes/admin/configuracion/unidades';
import type { GrupoNavegacion } from './tipos';

/** Grupo «Configuración» del ERP. Solo pantallas que existen. */
export const grupoConfiguracion: GrupoNavegacion = {
    clave: 'configuracion',
    titulo: 'Configuración',
    elementos: [
        {
            titulo: 'Datos de la empresa',
            href: configuracionEdit.url('empresa'),
            icono: Building2,
            permiso: 'configuracion.empresa.consultar',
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
};
