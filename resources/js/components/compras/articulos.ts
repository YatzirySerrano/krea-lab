import type { ArticuloEnFormulario } from '@/types/compras';
import type { ArticuloResumen } from '@/types/inventario';

/**
 * Artículo de un formulario de edición → valor inicial del selector de artículos. La existencia y los costos
 * no se conocen aquí y estos formularios no los muestran.
 */
export function articuloParaSelector(
    articulo: ArticuloEnFormulario,
): ArticuloResumen {
    return {
        tipo: '',
        existencia: '0',
        costo_promedio: null,
        costo_referencia: null,
        controla_lotes: false,
        ...articulo,
    };
}
