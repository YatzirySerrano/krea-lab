import type { TonoSemantico } from '@/types';
import type { EstadoCotizacionProveedor } from '@/types/compras';

const tonos: Record<EstadoCotizacionProveedor, TonoSemantico> = {
    recibida: 'info',
    seleccionada: 'exito',
    descartada: 'neutro',
    convertida: 'neutro',
};

/**
 * Tono del indicador para cada estado de una cotización de proveedor.
 */
export function tonoEstadoCotizacion(
    estado: EstadoCotizacionProveedor,
): TonoSemantico {
    return tonos[estado];
}
