<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { FiltroReporte } from '@/types/reportes';
import { consultaFiltros } from './formato';

/**
 * Barra de filtros común a todos los reportes. El periodo son días
 * comerciales (America/Mexico_City); el servidor valida cada valor.
 */
const props = defineProps<{
    url: string;
    disponibles: FiltroReporte[];
    valores: Record<string, string>;
}>();

const estado = reactive<Record<string, string>>(
    Object.fromEntries(
        props.disponibles.flatMap((filtro) =>
            filtro.tipo === 'rango'
                ? [
                      ['desde', props.valores.desde ?? ''],
                      ['hasta', props.valores.hasta ?? ''],
                  ]
                : [[filtro.clave, props.valores[filtro.clave] ?? '']],
        ),
    ),
);

function aplicar(): void {
    router.get(props.url, consultaFiltros(estado), {
        preserveScroll: true,
        replace: true,
    });
}
</script>

<template>
    <form
        v-if="disponibles.length > 0"
        class="flex flex-wrap items-end gap-2 px-4 py-3 md:px-6"
        role="search"
        aria-label="Filtros del reporte"
        @submit.prevent="aplicar"
    >
        <template v-for="filtro in disponibles" :key="filtro.clave">
            <template v-if="filtro.tipo === 'rango'">
                <label
                    class="flex flex-col gap-1 text-xs text-muted-foreground"
                >
                    Desde
                    <Input
                        v-model="estado.desde"
                        type="date"
                        class="h-8 w-36 md:text-compacto"
                    />
                </label>
                <label
                    class="flex flex-col gap-1 text-xs text-muted-foreground"
                >
                    Hasta
                    <Input
                        v-model="estado.hasta"
                        type="date"
                        class="h-8 w-36 md:text-compacto"
                    />
                </label>
            </template>
            <label
                v-else-if="filtro.tipo === 'seleccion'"
                class="flex flex-col gap-1 text-xs text-muted-foreground"
            >
                {{ filtro.etiqueta }}
                <SelectorFiltro
                    v-model="estado[filtro.clave]"
                    :opciones="filtro.opciones"
                    :etiqueta="filtro.etiqueta"
                />
            </label>
            <label
                v-else
                class="flex flex-col gap-1 text-xs text-muted-foreground"
            >
                {{ filtro.etiqueta }}
                <Input
                    v-model="estado[filtro.clave]"
                    type="search"
                    class="h-8 w-48 md:text-compacto"
                />
            </label>
        </template>
        <Button type="submit" size="sm" variant="outline">Aplicar</Button>
    </form>
</template>
