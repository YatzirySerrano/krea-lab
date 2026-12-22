<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { RangoDias } from '@/types/finanzas';

/**
 * Rango de días comerciales (zona America/Mexico_City) para tablero y reportes.
 */
const props = withDefaults(
    defineProps<{
        url: string;
        rango: RangoDias;
        extra?: Record<string, string>;
    }>(),
    { extra: () => ({}) },
);

const valores = reactive({
    desde: props.rango.desde,
    hasta: props.rango.hasta,
});

function aplicar(): void {
    router.get(
        props.url,
        { ...props.extra, desde: valores.desde, hasta: valores.hasta },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
</script>

<template>
    <form class="flex flex-wrap items-end gap-2" @submit.prevent="aplicar">
        <label class="flex flex-col gap-1 text-xs text-muted-foreground">
            Desde
            <Input
                v-model="valores.desde"
                type="date"
                class="h-8 w-36 md:text-compacto"
            />
        </label>
        <label class="flex flex-col gap-1 text-xs text-muted-foreground">
            Hasta
            <Input
                v-model="valores.hasta"
                type="date"
                class="h-8 w-36 md:text-compacto"
            />
        </label>
        <slot />
        <Button type="submit" size="sm" variant="outline">Aplicar</Button>
    </form>
</template>
