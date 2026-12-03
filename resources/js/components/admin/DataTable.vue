<script setup lang="ts" generic="T extends object">
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import type { AlineacionColumna, ColumnaTabla } from '@/types';

const props = withDefaults(
    defineProps<{
        columnas: ColumnaTabla[];
        filas: T[];
        claveFila?: (fila: T, indice: number) => string | number;
        tituloVacio?: string;
        descripcionVacia?: string;
        etiqueta?: string;
        alturaMaxima?: string;
    }>(),
    {
        claveFila: undefined,
        tituloVacio: 'No hay registros',
        descripcionVacia: undefined,
        etiqueta: undefined,
        alturaMaxima: undefined,
    },
);

defineSlots<
    {
        vacio?: () => unknown;
    } & {
        [celda: `celda-${string}`]: (props: {
            fila: T;
            valor: unknown;
            indice: number;
        }) => unknown;
    }
>();

const clasesAlineacion: Record<AlineacionColumna, string> = {
    izquierda: 'text-left',
    centro: 'text-center',
    derecha: 'text-right',
};

function claseColumna(columna: ColumnaTabla): string {
    return cn(
        clasesAlineacion[columna.alineacion ?? 'izquierda'],
        columna.ocultarEnMovil && 'hidden md:table-cell',
        columna.class,
    );
}

function valorCelda(fila: T, clave: string): unknown {
    return (fila as Record<string, unknown>)[clave];
}

function textoCelda(valor: unknown): string {
    if (valor === null || valor === undefined || valor === '') {
        return '—';
    }

    return String(valor);
}

function obtenerClave(fila: T, indice: number): string | number {
    if (props.claveFila) {
        return props.claveFila(fila, indice);
    }

    const id = (fila as Record<string, unknown>).id;

    return typeof id === 'string' || typeof id === 'number' ? id : indice;
}
</script>

<template>
    <div class="min-w-0 border-y bg-surface sm:rounded-md sm:border">
        <Table
            class="text-compacto"
            :style="alturaMaxima ? { maxHeight: alturaMaxima } : undefined"
        >
            <TableCaption v-if="etiqueta" class="sr-only">
                {{ etiqueta }}
            </TableCaption>
            <TableHeader
                class="sticky top-0 z-10 bg-surface-sunken [&_tr]:border-b"
            >
                <TableRow class="hover:bg-transparent">
                    <TableHead
                        v-for="columna in columnas"
                        :key="columna.clave"
                        scope="col"
                        :class="claseColumna(columna)"
                        :style="
                            columna.ancho ? { width: columna.ancho } : undefined
                        "
                    >
                        {{ columna.titulo }}
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                <template v-if="filas.length > 0">
                    <TableRow
                        v-for="(fila, indice) in filas"
                        :key="obtenerClave(fila, indice)"
                    >
                        <TableCell
                            v-for="columna in columnas"
                            :key="columna.clave"
                            :class="claseColumna(columna)"
                        >
                            <slot
                                :name="`celda-${columna.clave}`"
                                :fila="fila"
                                :valor="valorCelda(fila, columna.clave)"
                                :indice="indice"
                            >
                                {{
                                    textoCelda(valorCelda(fila, columna.clave))
                                }}
                            </slot>
                        </TableCell>
                    </TableRow>
                </template>
                <TableRow v-else class="hover:bg-transparent">
                    <TableCell :colspan="columnas.length" class="p-0">
                        <slot name="vacio">
                            <EstadoVacio
                                :titulo="tituloVacio"
                                :descripcion="descripcionVacia"
                            />
                        </slot>
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>
    </div>
</template>
