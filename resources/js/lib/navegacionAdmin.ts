import { grupoCatalogo } from './navegacion/catalogo';
import { grupoComercial } from './navegacion/comercial';
import { grupoCompras } from './navegacion/compras';
import { grupoConfiguracion } from './navegacion/configuracion';
import { grupoFinanzas } from './navegacion/finanzas';
import { grupoInicio } from './navegacion/inicio';
import { grupoInventario } from './navegacion/inventario';
import { grupoPersonal } from './navegacion/personal';
import { grupoProduccion } from './navegacion/produccion';
import { grupoReportes } from './navegacion/reportes';
import { grupoSeguridad } from './navegacion/seguridad';
import { elementosPosventa } from './navegacion/posventa';
import { elementosPuntoVenta } from './navegacion/puntoVenta';
import { grupoTienda } from './navegacion/tienda';
import { elementosTiendaEnLinea } from './navegacion/tiendaEnLinea';
import type { GrupoNavegacion } from './navegacion/tipos';

export type { ElementoNavegacion, GrupoNavegacion } from './navegacion/tipos';

/**
 * Navegación del ERP por departamento funcional. Cada grupo vive en su propio archivo de
 * `lib/navegacion/` (un módulo es dueño de su archivo). Solo se listan pantallas que existen;
 * los grupos sin elementos visibles para el usuario se ocultan.
 */
export const navegacionAdmin: GrupoNavegacion[] = [
    grupoInicio,
    {
        ...grupoComercial,
        elementos: [
            ...grupoComercial.elementos,
            ...elementosPuntoVenta,
            ...elementosPosventa,
        ],
    },
    grupoCatalogo,
    grupoInventario,
    grupoCompras,
    grupoProduccion,
    grupoFinanzas,
    grupoPersonal,
    {
        ...grupoTienda,
        elementos: [...grupoTienda.elementos, ...elementosTiendaEnLinea],
    },
    grupoReportes,
    grupoConfiguracion,
    grupoSeguridad,
];

/**
 * Devuelve solo los grupos con al menos un elemento permitido.
 */
export function filtrarNavegacion(
    grupos: readonly GrupoNavegacion[],
    puede: (permiso: string) => boolean,
): GrupoNavegacion[] {
    return grupos
        .map((grupo) => ({
            ...grupo,
            elementos: grupo.elementos.filter((elemento) =>
                (Array.isArray(elemento.permiso)
                    ? elemento.permiso
                    : [elemento.permiso]
                ).some(puede),
            ),
        }))
        .filter((grupo) => grupo.elementos.length > 0);
}

/**
 * Elige el `href` activo: la coincidencia más específica (más larga) entre la
 * ruta actual y los elementos visibles, respetando límites de segmento.
 */
export function resolverHrefActivo(
    grupos: readonly GrupoNavegacion[],
    rutaActual: string,
): string | null {
    const ruta = rutaActual.replace(/\/+$/, '') || '/';
    let mejor: string | null = null;

    for (const grupo of grupos) {
        for (const { href } of grupo.elementos) {
            const coincide = ruta === href || ruta.startsWith(`${href}/`);

            if (coincide && (mejor === null || href.length > mejor.length)) {
                mejor = href;
            }
        }
    }

    return mejor;
}
