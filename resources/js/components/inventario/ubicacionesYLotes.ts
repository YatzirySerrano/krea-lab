import { useHttp } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import type { Ref } from 'vue';
import { existencias as existenciasArticulo } from '@/routes/admin/inventario/articulos';
import type { OpcionSelector } from '@/types';
import type {
    ExistenciaDetallada,
    UbicacionesPorAlmacen,
} from '@/types/inventario';
import { formatearCantidad } from './formato';

/**
 * Ubicaciones activas del almacén indicado. El servidor las envía agrupadas por id de almacén; si no hay
 * ninguna, PHP serializa el arreglo vacío como `[]`.
 */
export function ubicacionesDe(
    mapa: UbicacionesPorAlmacen,
    almacenId: string | number | null | undefined,
): OpcionSelector[] {
    if (Array.isArray(mapa) || almacenId === null || almacenId === undefined) {
        return [];
    }

    return (mapa as Record<string, OpcionSelector[]>)[String(almacenId)] ?? [];
}

export type SugerenciaLote = {
    codigo: string;
    descripcion: string;
};

/**
 * Existencias del artículo por almacén, ubicación y lote, para sugerir lotes en salidas y transferencias.
 * Se vuelven a consultar al cambiar de artículo; el filtrado por almacén y ubicación es local.
 */
export function useExistenciasArticulo(
    articuloId: Ref<number | null>,
    almacenId: Ref<string>,
    ubicacionId: Ref<string>,
) {
    const filas = ref<ExistenciaDetallada[]>([]);
    const http = useHttp<
        Record<string, never>,
        { controla_lotes: boolean; existencias: ExistenciaDetallada[] }
    >({});
    let secuencia = 0;

    async function consultar(id: number | null): Promise<void> {
        const actual = ++secuencia;
        filas.value = [];

        if (id === null) {
            return;
        }

        try {
            const respuesta = await http.submit(existenciasArticulo(id));

            if (actual === secuencia) {
                filas.value = respuesta.existencias;
            }
        } catch {
            if (actual === secuencia) {
                filas.value = [];
            }
        }
    }

    watch(articuloId, (id) => void consultar(id), { immediate: true });

    const delOrigen = computed(() =>
        filas.value.filter(
            (fila) =>
                String(fila.almacen_id) === almacenId.value &&
                (ubicacionId.value === '' ||
                    String(fila.ubicacion_almacen_id ?? '') ===
                        ubicacionId.value),
        ),
    );

    const sugerenciasLote = computed<SugerenciaLote[]>(() => {
        const porCodigo = new Map<string, SugerenciaLote>();

        for (const fila of delOrigen.value) {
            if (fila.lote === null || porCodigo.has(fila.lote)) {
                continue;
            }

            const partes = [`${formatearCantidad(fila.cantidad)} disp.`];

            if (fila.ubicacion) {
                partes.push(fila.ubicacion);
            }

            if (fila.caducidad) {
                partes.push(`cad. ${fila.caducidad}`);
            }

            porCodigo.set(fila.lote, {
                codigo: fila.lote,
                descripcion: partes.join(' · '),
            });
        }

        return [...porCodigo.values()];
    });

    return {
        filas,
        delOrigen,
        sugerenciasLote,
        cargando: computed(() => http.processing),
    };
}
