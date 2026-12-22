/**
 * Utilidades de presentación de la tienda pública. Los importes se formatean con
 * `formatearCentavos` (`components/catalogo/importes.ts`), que usa aritmética entera.
 */
import type { Disponibilidad } from '@/types/tienda';

const formatoFecha = new Intl.DateTimeFormat('es-MX', {
    dateStyle: 'long',
    timeZone: 'America/Mexico_City',
});

/** Fecha ISO-8601 (UTC) en la zona comercial. */
export function formatearFecha(iso: string): string {
    return formatoFecha.format(new Date(iso));
}

export const etiquetasDisponibilidad: Record<Disponibilidad, string> = {
    en_existencia: 'En existencia',
    bajo_pedido: 'Fabricación bajo pedido',
    agotado: 'Agotado',
};
