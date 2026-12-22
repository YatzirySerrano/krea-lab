import {
    BellRing,
    Calculator,
    CalendarClock,
    Cog,
    Gauge,
    ListTree,
    Tags,
} from '@lucide/vue';
import { index as alertasIndex } from '@/routes/admin/maquinaria/alertas';
import { index as mantenimientosIndex } from '@/routes/admin/maquinaria/mantenimientos';
import { index as maquinasIndex } from '@/routes/admin/maquinaria/maquinas';
import { index as tiposMaquinaIndex } from '@/routes/admin/maquinaria/tipos';
import { index as costeoIndex } from '@/routes/admin/produccion/costeo';
import { index as recetasIndex } from '@/routes/admin/produccion/recetas';
import { index as tarifasIndex } from '@/routes/admin/produccion/tarifas';
import type { GrupoNavegacion } from './tipos';

/**
 * Grupo «Producción» del ERP: recetas, costeo, tarifas y maquinaria. Solo pantallas que existen;
 * las órdenes de producción se agregarán con su bloque.
 */
export const grupoProduccion: GrupoNavegacion = {
    clave: 'produccion',
    titulo: 'Producción',
    elementos: [
        {
            titulo: 'Recetas',
            href: recetasIndex.url(),
            icono: ListTree,
            permiso: 'produccion.recetas.consultar',
        },
        {
            titulo: 'Costeo',
            href: costeoIndex.url(),
            icono: Calculator,
            permiso: 'produccion.costos.consultar',
        },
        {
            titulo: 'Tarifas de costeo',
            href: tarifasIndex.url(),
            icono: Gauge,
            permiso: 'produccion.costos.consultar',
        },
        {
            titulo: 'Máquinas',
            href: maquinasIndex.url(),
            icono: Cog,
            permiso: 'maquinaria.maquinas.consultar',
        },
        {
            titulo: 'Mantenimientos',
            href: mantenimientosIndex.url(),
            icono: CalendarClock,
            permiso: 'maquinaria.mantenimientos.consultar',
        },
        {
            titulo: 'Alertas de mantenimiento',
            href: alertasIndex.url(),
            icono: BellRing,
            permiso: 'maquinaria.mantenimientos.consultar',
        },
        {
            titulo: 'Tipos de máquina',
            href: tiposMaquinaIndex.url(),
            icono: Tags,
            permiso: 'maquinaria.maquinas.administrar',
        },
    ],
};
