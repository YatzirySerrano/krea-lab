<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Search, X } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import { Input } from '@/components/ui/input';
import type { ValorFiltro } from '@/types';

const props = withDefaults(
    defineProps<{
        url: string;
        filtros?: Record<string, ValorFiltro>;
        parametroBusqueda?: string;
        placeholder?: string;
        retraso?: number;
    }>(),
    {
        filtros: () => ({}),
        parametroBusqueda: 'buscar',
        placeholder: 'Buscar…',
        retraso: 300,
    },
);

defineSlots<{
    default?: (props: {
        aplicar: (cambios: Record<string, ValorFiltro>) => void;
    }) => unknown;
    acciones?: () => unknown;
}>();

function valorInicial(): string {
    const valor = props.filtros[props.parametroBusqueda];

    return valor === null || valor === undefined ? '' : String(valor);
}

const busqueda = ref<string>(valorInicial());

watch(
    () => props.filtros[props.parametroBusqueda],
    () => {
        const valorServidor = valorInicial();

        if (valorServidor !== busqueda.value.trim()) {
            busqueda.value = valorServidor;
        }
    },
);

function limpiarConsulta(
    consulta: Record<string, ValorFiltro>,
): Record<string, string | number | boolean> {
    return Object.fromEntries(
        Object.entries(consulta).filter(
            (entrada): entrada is [string, string | number | boolean] =>
                entrada[1] !== null &&
                entrada[1] !== undefined &&
                entrada[1] !== '',
        ),
    );
}

function aplicar(cambios: Record<string, ValorFiltro> = {}): void {
    const consulta = limpiarConsulta({
        ...props.filtros,
        [props.parametroBusqueda]: busqueda.value.trim(),
        ...cambios,
        page: undefined,
    });

    router.get(props.url, consulta, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const aplicarConRetraso = useDebounceFn(() => aplicar(), props.retraso);

function alEscribir(valor: string | number): void {
    busqueda.value = String(valor);
    void aplicarConRetraso();
}

function limpiarBusqueda(): void {
    busqueda.value = '';
    aplicar();
}
</script>

<template>
    <div
        class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:flex-wrap sm:items-center md:px-6"
        role="search"
    >
        <div class="relative w-full sm:max-w-xs">
            <Search
                class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                :model-value="busqueda"
                type="search"
                :placeholder="placeholder"
                :aria-label="placeholder"
                class="h-8 pr-8 pl-8 text-compacto md:text-compacto [&::-webkit-search-cancel-button]:hidden"
                @update:model-value="alEscribir"
                @keydown.enter.prevent="aplicar()"
            />
            <button
                v-if="busqueda"
                type="button"
                class="absolute top-1/2 right-1.5 flex size-5 -translate-y-1/2 items-center justify-center rounded-sm text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                aria-label="Limpiar búsqueda"
                @click="limpiarBusqueda"
            >
                <X class="size-3.5" />
            </button>
        </div>
        <div v-if="$slots.default" class="flex flex-wrap items-center gap-2">
            <slot :aplicar="aplicar" />
        </div>
        <div v-if="$slots.acciones" class="flex items-center gap-2 sm:ml-auto">
            <slot name="acciones" />
        </div>
    </div>
</template>
