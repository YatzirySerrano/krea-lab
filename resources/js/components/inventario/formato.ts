/**
 * Presentación de cantidades, costos e importes del inventario y compras (es-MX, MXN).
 *
 * Los valores exactos llegan del servidor como cadenas decimales; aquí solo se formatean para lectura.
 * La conversión de centavos a pesos para formularios se hace desplazando el punto decimal en la cadena,
 * sin pasar por aritmética de punto flotante.
 */

const formatoMoneda = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
});

const formatoCostoUnitario = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
    minimumFractionDigits: 2,
    maximumFractionDigits: 4,
});

const formatoCantidadNumero = new Intl.NumberFormat('es-MX', {
    maximumFractionDigits: 4,
});

export function formatearCentavos(centavos: number | null | undefined): string {
    if (centavos === null || centavos === undefined) {
        return '—';
    }

    return formatoMoneda.format(centavos / 100);
}

export function formatearCantidad(valor: string | null | undefined): string {
    if (valor === null || valor === undefined || valor === '') {
        return '—';
    }

    return formatoCantidadNumero.format(Number(valor));
}

/**
 * Costo unitario en centavos por unidad (cadena) → texto en pesos por unidad.
 */
export function formatearCostoUnitario(
    centavosPorUnidad: string | null | undefined,
): string {
    if (centavosPorUnidad === null || centavosPorUnidad === undefined) {
        return '—';
    }

    return formatoCostoUnitario.format(
        Number(centavosAPesos(centavosPorUnidad)),
    );
}

/**
 * Centavos (cadena decimal) → pesos (cadena decimal) sin ceros sobrantes. Ej.: "35.500000" → "0.355".
 */
export function centavosAPesos(valor: string): string {
    const texto = valor.trim();
    const negativo = texto.startsWith('-');
    const [enteroOriginal = '0', fraccionOriginal = ''] = texto
        .replace(/^[-+]/, '')
        .split('.');
    const entero = enteroOriginal.padStart(3, '0');
    const pesosEntero = entero.slice(0, -2).replace(/^0+(?=\d)/, '');
    const pesosFraccion = `${entero.slice(-2)}${fraccionOriginal}`.replace(
        /0+$/,
        '',
    );
    const resultado =
        pesosFraccion === '' ? pesosEntero : `${pesosEntero}.${pesosFraccion}`;

    return negativo && resultado !== '0' ? `-${resultado}` : resultado;
}

/**
 * Estimación local de `redondeo(cantidad × pesos × 100)` en centavos. Solo para vista previa:
 * los importes válidos son siempre los que calcula el servidor.
 */
export function estimarImporteCentavos(
    cantidad: string,
    pesos: string,
): number {
    const valor = Number(cantidad) * Number(pesos) * 100;

    return Number.isFinite(valor) ? Math.round(valor) : 0;
}

/**
 * Clave UUID v4 para idempotencia de formularios (funciona también fuera de contextos seguros).
 */
export function nuevaClaveIdempotencia(): string {
    const bytes = new Uint8Array(16);
    globalThis.crypto.getRandomValues(bytes);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

/**
 * Fecha ISO (`AAAA-MM-DD`) → `DD/MM/AAAA`, sin conversión de zona horaria (es una fecha calendario).
 */
export function formatearFechaCalendario(
    valor: string | null | undefined,
): string {
    if (!valor) {
        return '—';
    }

    const [anio, mes, dia] = valor.slice(0, 10).split('-');

    return anio && mes && dia ? `${dia}/${mes}/${anio}` : valor;
}

/**
 * Indica si un valor decimal (cadena) es negativo.
 */
export function esNegativo(valor: string | null | undefined): boolean {
    return typeof valor === 'string' && valor.trim().startsWith('-');
}

/**
 * Quita ceros decimales sobrantes de una cadena decimal: "10.5000" → "10.5", "100.0000" → "100".
 */
export function sinCerosSobrantes(valor: string): string {
    return valor.includes('.')
        ? valor.replace(/0+$/, '').replace(/\.$/, '')
        : valor;
}
