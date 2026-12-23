import { FileDown, FileChartColumn } from '@lucide/vue';
import { index } from '@/routes/admin/reportes';
import { index as exportacionesIndex } from '@/routes/admin/reportes/exportaciones';
import type { GrupoNavegacion } from './tipos';

/** Grupo «Reportes» del ERP. Solo pantallas que existen. */
export const grupoReportes: GrupoNavegacion = {
    clave: 'reportes',
    titulo: 'Reportes',
    elementos: [
        {
            titulo: 'Reportes',
            href: index.url(),
            icono: FileChartColumn,
            permiso: [
                'reportes.ventas.consultar',
                'reportes.compras.consultar',
                'reportes.inventario.consultar',
                'reportes.produccion.consultar',
                'reportes.posventa.consultar',
                'reportes.personal.consultar',
                'finanzas.reportes.consultar',
                'punto_venta.cortes.consultar',
            ],
        },
        {
            titulo: 'Exportaciones',
            href: exportacionesIndex.url(),
            icono: FileDown,
            permiso: 'reportes.exportar',
        },
    ],
};
