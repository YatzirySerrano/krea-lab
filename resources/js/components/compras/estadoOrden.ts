import type { TonoSemantico } from '@/types';
import type { EstadoOrdenCompra } from '@/types/compras';

const tonos: Record<EstadoOrdenCompra, TonoSemantico> = {
    borrador: 'neutro',
    enviada: 'info',
    recibida_parcial: 'advertencia',
    recibida: 'exito',
    cancelada: 'peligro',
};

/**
 * Tono del indicador para cada estado de una orden de compra.
 */
export function tonoEstadoOrden(estado: EstadoOrdenCompra): TonoSemantico {
    return tonos[estado];
}
