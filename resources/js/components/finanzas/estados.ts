import type { TonoSemantico } from '@/types';

const tonos: Record<string, TonoSemantico> = {
    // Pedido
    borrador: 'neutro',
    confirmado: 'info',
    completado: 'exito',
    cancelado: 'peligro',
    // Estado de pago del pedido
    anticipo: 'advertencia',
    pagado: 'exito',
    saldo_a_favor: 'info',
    reembolsado: 'neutro',
    // Documentos de saldo
    pendiente: 'advertencia',
    parcial: 'advertencia',
    liquidado: 'exito',
    // Pagos y transferencias
    registrado: 'exito',
    // Periodos
    abierto: 'exito',
    cerrado: 'neutro',
    reabierto: 'advertencia',
    // Entrega y fabricación
    entregado: 'exito',
    cancelada: 'peligro',
    en_proceso: 'info',
    terminada: 'exito',
    no_requiere: 'neutro',
};

/**
 * Tono del indicador para los estados comerciales y financieros (los valores de los enums del servidor).
 */
export function tonoEstado(estado: string): TonoSemantico {
    return tonos[estado] ?? 'neutro';
}

/**
 * Clase de texto para importes con signo: negativos en tono de peligro.
 */
export function claseImporte(centavos: number): string {
    return centavos < 0 ? 'text-danger-foreground' : '';
}

export const claseSeccion = 'rounded-md border bg-surface';
export const claseTituloSeccion =
    'border-b px-4 py-2.5 text-compacto font-medium';
export const claseInput = 'h-8 md:text-compacto';
