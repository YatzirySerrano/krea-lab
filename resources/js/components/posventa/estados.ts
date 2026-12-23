import type { TonoSemantico } from '@/types';

const tonos: Record<string, TonoSemantico> = {
    // Devoluciones y reclamaciones
    solicitada: 'advertencia',
    aprobada: 'info',
    en_diagnostico: 'info',
    recibida: 'info',
    resuelta: 'exito',
    rechazada: 'peligro',
    cancelada: 'neutro',
    // Cotizaciones
    borrador: 'neutro',
    enviada: 'info',
    aceptada: 'exito',
    reemplazada: 'neutro',
    convertida: 'exito',
    vencida: 'advertencia',
};

/** Tono del indicador para los estados de posventa y cotizaciones (valores de los enums del servidor). */
export function tonoPosventa(estado: string): TonoSemantico {
    return tonos[estado] ?? 'neutro';
}

/** Tamaño legible de un archivo. */
export function formatearTamano(bytes: number): string {
    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}
