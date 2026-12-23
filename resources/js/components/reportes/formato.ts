import { formatearCentavos } from '@/components/catalogo/importes';
import { formatearCantidad } from '@/components/inventario/formato';
import type { ColumnaReporte, ValorCelda } from '@/types/reportes';

const formatoEntero = new Intl.NumberFormat('es-MX');

/**
 * Texto de una celda según el tipo de columna. Solo presenta: los valores
 * (centavos, decimales exactos) los calcula el servidor.
 */
export function formatearCelda(
    columna: ColumnaReporte,
    valor: ValorCelda | undefined,
): string {
    if (valor === null || valor === undefined || valor === '') {
        return '—';
    }

    switch (columna.tipo) {
        case 'centavos':
            return formatearCentavos(Number(valor));
        case 'entero':
            return formatoEntero.format(Number(valor));
        case 'cantidad':
            return formatearCantidad(String(valor));
        case 'porcentaje':
            return `${valor} %`;
        default:
            return String(valor);
    }
}

export function esNumerica(columna: ColumnaReporte): boolean {
    return ['centavos', 'entero', 'cantidad', 'porcentaje'].includes(
        columna.tipo,
    );
}

/**
 * Consulta de filtros sin valores vacíos (para enlaces de exportar e imprimir).
 */
export function consultaFiltros(
    filtros: Record<string, string>,
    extra: Record<string, string> = {},
): Record<string, string> {
    return Object.fromEntries(
        Object.entries({ ...filtros, ...extra }).filter(
            ([, valor]) => valor !== '' && valor !== null,
        ),
    );
}
