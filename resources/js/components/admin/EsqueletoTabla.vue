<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';

/**
 * Esqueleto de tabla del ERP para props diferidas o cargas parciales.
 * Anuncia «Cargando» a lectores de pantalla; las barras son decorativas.
 */
withDefaults(
    defineProps<{
        filas?: number;
        columnas?: number;
        etiqueta?: string;
    }>(),
    { filas: 6, columnas: 5, etiqueta: 'Cargando datos' },
);

/** Anchos variados para que no parezca una rejilla uniforme. */
const anchos = ['w-3/4', 'w-1/2', 'w-2/3', 'w-5/12', 'w-1/3', 'w-7/12'];
</script>

<template>
    <div
        class="overflow-hidden rounded-md border bg-surface"
        role="status"
        :aria-label="etiqueta"
        data-esqueleto="tabla"
    >
        <div
            class="grid gap-4 border-b bg-surface-sunken px-4 py-2.5"
            :style="{
                gridTemplateColumns: `repeat(${columnas}, minmax(0, 1fr))`,
            }"
            aria-hidden="true"
        >
            <Skeleton
                v-for="columna in columnas"
                :key="columna"
                class="h-3 w-1/2"
            />
        </div>
        <div class="divide-y" aria-hidden="true">
            <div
                v-for="fila in filas"
                :key="fila"
                class="grid gap-4 px-4 py-3"
                :style="{
                    gridTemplateColumns: `repeat(${columnas}, minmax(0, 1fr))`,
                }"
            >
                <Skeleton
                    v-for="columna in columnas"
                    :key="columna"
                    class="h-3.5"
                    :class="anchos[(fila + columna) % anchos.length]"
                />
            </div>
        </div>
        <span class="sr-only">{{ etiqueta }}</span>
    </div>
</template>
