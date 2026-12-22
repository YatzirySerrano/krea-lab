import type { TonoSemantico } from '@/types';

/** Tono del indicador de estado de un conteo físico. */
export function tonoEstadoConteo(estado: string): TonoSemantico {
    switch (estado) {
        case 'en_conteo':
            return 'info';
        case 'cerrado':
            return 'exito';
        case 'cancelado':
            return 'neutro';
        default:
            return 'advertencia';
    }
}
