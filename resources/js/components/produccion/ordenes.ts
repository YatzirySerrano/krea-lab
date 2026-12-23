import type { TonoSemantico } from '@/types';
import type { EstadoOrdenProduccion } from '@/types/produccion';

/**
 * Presentación de órdenes de producción: tono por estado. Las transiciones válidas las decide el servidor.
 */
const tonos: Record<EstadoOrdenProduccion, TonoSemantico> = {
    borrador: 'neutro',
    planificada: 'info',
    en_cola: 'info',
    en_proceso: 'advertencia',
    pausada: 'peligro',
    control_calidad: 'advertencia',
    terminada: 'exito',
    rechazada: 'peligro',
    cancelada: 'neutro',
};

export function tonoEstadoOrden(estado: EstadoOrdenProduccion): TonoSemantico {
    return tonos[estado];
}

/** Etiquetas de los componentes de costo de la instantánea y del costo real. */
export const etiquetasCosto: Record<string, string> = {
    materiales: 'Materiales',
    insumos: 'Insumos',
    empaque: 'Empaque',
    maquina: 'Máquina',
    mano_obra: 'Mano de obra',
    indirectos: 'Indirectos',
    otros: 'Otros',
    total: 'Total',
};

/** Etiquetas de las varianzas (positivo = desfavorable). */
export const etiquetasVarianza: Record<string, string> = {
    cantidad_material: 'Cantidad de material',
    precio_material: 'Precio de material',
    tiempo_maquina: 'Tiempo de máquina',
    mano_obra: 'Mano de obra',
    rendimiento: 'Rendimiento (rechazos)',
    total: 'Total',
};
