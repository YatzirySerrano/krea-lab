import type { TonoSemantico } from '@/types';

const formatoMoneda = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
});

/**
 * Presenta centavos enteros como moneda MXN. Divide entero y fracción con
 * aritmética entera para no depender de flotantes al formatear.
 */
export function formatearCentavos(centavos: number | null | undefined): string {
    if (centavos === null || centavos === undefined) {
        return '—';
    }

    const signo = centavos < 0 ? '-' : '';
    const absoluto = Math.abs(centavos);
    const pesos = Math.trunc(absoluto / 100);
    const fraccion = String(absoluto % 100).padStart(2, '0');
    const enteros = formatoMoneda.format(pesos);

    return `${signo}${enteros}.${fraccion}`;
}

/**
 * Patrón aceptado por el servidor para importes en pesos.
 */
export const PATRON_PESOS = '^\\d{1,10}(\\.\\d{1,2})?$';

export function tonoEstadoProducto(estado: string): TonoSemantico {
    if (estado === 'publicado') {
        return 'exito';
    }

    return estado === 'archivado' ? 'neutro' : 'advertencia';
}
