const formatoMoneda = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
    minimumFractionDigits: 2,
});

/** Formatea un importe en centavos (entero) como MXN. */
export function formatearPrecio(centavos: number): string {
    return formatoMoneda.format(centavos / 100);
}

/** ¿El enlace sale del sitio? (se abre con <a>, no con Inertia). */
export function esEnlaceExterno(url: string): boolean {
    return /^(https?:|mailto:|tel:)/.test(url) && !url.startsWith(origen());
}

function origen(): string {
    return typeof window === 'undefined' ? '\u0000' : window.location.origin;
}
