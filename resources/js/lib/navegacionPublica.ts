import { home } from '@/routes';
import { buscar, catalogo } from '@/routes/tienda';
import { index as carrito } from '@/routes/tienda/carrito';
import { index as colecciones } from '@/routes/tienda/colecciones';

/**
 * Navegación de la tienda pública.
 *
 * Solo destinos que existen hoy. Al publicar una página nueva (catálogo,
 * servicios, contacto…) agrégala aquí con su ruta de Wayfinder. Un elemento con
 * `hijos` se muestra como menú desplegable (clic, hover y teclado).
 *
 * `accesosPublicos`: búsqueda y carrito. `null` = oculto (nunca botones sin función).
 */
export type ElementoNavegacionPublica = {
    titulo: string;
    href: string;
    /** Activo solo con coincidencia exacta de ruta (p. ej. Inicio). */
    exacto?: boolean;
    descripcion?: string;
    hijos?: ElementoNavegacionPublica[];
};

export type AccesosPublicos = {
    busqueda: string | null;
    carrito: string | null;
};

export const navegacionPublica: ElementoNavegacionPublica[] = [
    { titulo: 'Inicio', href: home().url, exacto: true },
    { titulo: 'Catálogo', href: catalogo().url },
    { titulo: 'Colecciones', href: colecciones().url },
];

export const accesosPublicos: AccesosPublicos = {
    busqueda: buscar().url,
    carrito: carrito().url,
};

/** Ruta (sin dominio ni consulta) para comparar con la URL actual. */
function ruta(href: string): string {
    return new URL(href, 'http://local').pathname.replace(/\/+$/, '') || '/';
}

export function estaActivoPublico(
    elemento: ElementoNavegacionPublica,
    urlActual: string,
): boolean {
    const actual = ruta(urlActual);
    const destino = ruta(elemento.href);

    if (elemento.exacto || destino === '/') {
        return actual === destino;
    }

    return (
        actual === destino ||
        actual.startsWith(`${destino}/`) ||
        (elemento.hijos ?? []).some((hijo) =>
            estaActivoPublico(hijo, urlActual),
        )
    );
}
