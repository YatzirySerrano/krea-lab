import type { TonoSemantico } from '@/types';

/**
 * Convierte pesos capturados (texto, hasta dos decimales) a centavos enteros sin usar flotantes.
 * Devuelve `null` si el texto está vacío o no es un importe válido. Solo para mostrar; el servidor recalcula.
 */
export function pesosACentavos(
    texto: string | null | undefined,
): number | null {
    const limpio = (texto ?? '').trim();

    if (!/^\d{1,10}(\.\d{1,2})?$/.test(limpio)) {
        return null;
    }

    const [enteros, fraccion = ''] = limpio.split('.');

    return Number(enteros) * 100 + Number(fraccion.padEnd(2, '0'));
}

/**
 * Centavos enteros a texto en pesos para un campo de captura (12345 → "123.45").
 */
export function centavosATexto(centavos: number): string {
    const absoluto = Math.abs(centavos);

    return `${centavos < 0 ? '-' : ''}${Math.trunc(absoluto / 100)}.${String(absoluto % 100).padStart(2, '0')}`;
}

/**
 * Denominaciones de la moneda nacional (billetes y monedas en circulación) para el arqueo.
 * Es un hecho monetario, no un dato comercial.
 */
export const DENOMINACIONES_MXN: number[] = [
    100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50,
];

export function tonoDiferencia(centavos: number | null): TonoSemantico {
    if (centavos === null || centavos === 0) {
        return 'exito';
    }

    return centavos < 0 ? 'peligro' : 'advertencia';
}

export function tonoSesion(estado: string): TonoSemantico {
    return estado === 'abierta' ? 'info' : 'neutro';
}
