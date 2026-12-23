import { home } from '@/routes';
import { buscar, catalogo } from '@/routes/tienda';
import { index as carrito } from '@/routes/tienda/carrito';
import type { DatosTienda } from '@/types/tienda';

/**
 * Navegación de la tienda pública.
 *
 * Base fija: Inicio y Catálogo (siempre existen). Las páginas editoriales del encabezado
 * (`DESTINOS_EDITORIALES`) solo aparecen si están publicadas: se toman de los enlaces del pie
 * administrable (`DatosTienda.pie.columnas`, que el servidor arma únicamente con páginas publicadas),
 * con el texto que el ERP les da. Un elemento con `hijos` se muestra como menú desplegable.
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
];

/** Rutas (en orden) de las páginas del CMS que pueden ir en el encabezado si están publicadas. */
export const DESTINOS_EDITORIALES = [
    '/servicios/personalizacion',
    '/servicios/impresion-3d',
    '/servicios/grabado-laser',
    '/paginas/nosotros',
    '/paginas/contacto',
] as const;

/**
 * Navegación principal con lo que exista: base + páginas editoriales publicadas (según el pie).
 * Sin datos de la tienda (portal, errores sin props compartidas) devuelve solo la base.
 */
export function construirNavegacionPublica(
    pie: DatosTienda['pie'] | null | undefined,
): ElementoNavegacionPublica[] {
    const publicados = new Map<string, { texto: string; url: string }>();

    for (const columna of pie?.columnas ?? []) {
        for (const enlace of columna.enlaces) {
            const clave = ruta(enlace.url);

            if (!publicados.has(clave)) {
                publicados.set(clave, enlace);
            }
        }
    }

    const editoriales = DESTINOS_EDITORIALES.flatMap((destino) => {
        const enlace = publicados.get(destino);

        return enlace ? [{ titulo: enlace.texto, href: enlace.url }] : [];
    });

    return [...navegacionPublica, ...editoriales];
}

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
