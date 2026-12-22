import type { TonoSemantico } from '@/types';
import type { EstadoSolicitudCompra } from '@/types/compras';

const tonos: Record<EstadoSolicitudCompra, TonoSemantico> = {
    borrador: 'neutro',
    enviada: 'info',
    aprobada: 'exito',
    rechazada: 'peligro',
    convertida: 'neutro',
};

/**
 * Tono del indicador para cada estado de una solicitud de compra.
 */
export function tonoEstadoSolicitud(
    estado: EstadoSolicitudCompra,
): TonoSemantico {
    return tonos[estado];
}
