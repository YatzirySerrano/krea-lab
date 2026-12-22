<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';

/** Esqueleto de formulario o panel de detalle del ERP (etiqueta + campo por fila). */
withDefaults(
    defineProps<{
        campos?: number;
        etiqueta?: string;
    }>(),
    { campos: 4, etiqueta: 'Cargando formulario' },
);
</script>

<template>
    <div
        class="flex flex-col gap-5 rounded-md border bg-surface p-4 md:p-6"
        role="status"
        :aria-label="etiqueta"
        data-esqueleto="formulario"
    >
        <div
            v-for="campo in campos"
            :key="campo"
            class="flex flex-col gap-2"
            aria-hidden="true"
        >
            <Skeleton class="h-3 w-28" />
            <Skeleton class="h-9 w-full" />
        </div>
        <div class="flex justify-end gap-2 pt-2" aria-hidden="true">
            <Skeleton class="h-9 w-24" />
            <Skeleton class="h-9 w-28" />
        </div>
        <span class="sr-only">{{ etiqueta }}</span>
    </div>
</template>
