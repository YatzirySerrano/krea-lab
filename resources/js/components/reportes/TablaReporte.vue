<script setup lang="ts">
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import type { ColumnaReporte, FilaReporte } from '@/types/reportes';
import { esNumerica, formatearCelda } from './formato';

/**
 * Tabla densa de un reporte con fila de totales (sobre todo el conjunto
 * filtrado, no solo la página). Sirve en pantalla y en la vista imprimible.
 */
withDefaults(
    defineProps<{
        columnas: ColumnaReporte[];
        filas: FilaReporte[];
        totales?: FilaReporte | null;
        etiqueta: string;
        impresion?: boolean;
    }>(),
    { totales: null, impresion: false },
);

function claseCelda(columna: ColumnaReporte): string {
    return esNumerica(columna)
        ? 'text-right tabular-nums whitespace-nowrap'
        : 'text-left';
}
</script>

<template>
    <div
        :class="
            impresion
                ? 'tabla-impresion'
                : 'min-w-0 overflow-x-auto border-y bg-surface sm:rounded-md sm:border'
        "
    >
        <table
            class="w-full border-collapse"
            :class="impresion ? 'text-[10px]' : 'text-compacto'"
        >
            <caption class="sr-only">
                {{ etiqueta }}
            </caption>
            <thead
                :class="impresion ? '' : 'sticky top-0 z-10 bg-surface-sunken'"
            >
                <tr class="border-b text-xs text-muted-foreground">
                    <th
                        v-for="columna in columnas"
                        :key="columna.clave"
                        scope="col"
                        class="px-3 py-2 font-medium"
                        :class="claseCelda(columna)"
                    >
                        {{ columna.titulo }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="(fila, indice) in filas"
                    :key="indice"
                    class="fila border-b last:border-b-0"
                >
                    <td
                        v-for="columna in columnas"
                        :key="columna.clave"
                        class="px-3 py-1.5"
                        :class="claseCelda(columna)"
                    >
                        {{ formatearCelda(columna, fila[columna.clave]) }}
                    </td>
                </tr>
                <tr v-if="filas.length === 0">
                    <td :colspan="columnas.length" class="p-0">
                        <EstadoVacio
                            titulo="Sin datos para estos filtros"
                            descripcion="No hay registros en el periodo o con los filtros elegidos."
                        />
                    </td>
                </tr>
            </tbody>
            <tfoot v-if="totales && filas.length > 0">
                <tr class="border-t-2 font-medium">
                    <td
                        v-for="(columna, indice) in columnas"
                        :key="columna.clave"
                        class="px-3 py-2"
                        :class="claseCelda(columna)"
                    >
                        <template
                            v-if="
                                indice === 0 &&
                                (totales[columna.clave] ?? null) === null
                            "
                            >Total</template
                        >
                        <template v-else-if="totales[columna.clave] !== null">{{
                            formatearCelda(columna, totales[columna.clave])
                        }}</template>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</template>
