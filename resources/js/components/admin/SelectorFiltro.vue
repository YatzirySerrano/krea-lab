<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import type { OpcionSelector } from '@/types';

withDefaults(
    defineProps<{
        opciones: OpcionSelector[];
        etiqueta: string;
        textoTodos?: string;
        id?: string;
    }>(),
    {
        textoTodos: 'Todos',
        id: undefined,
    },
);

const valor = defineModel<string>({ default: '' });
</script>

<template>
    <div class="relative">
        <select
            :id="id"
            v-model="valor"
            :aria-label="etiqueta"
            class="h-8 w-full min-w-36 appearance-none rounded-md border border-input bg-transparent py-0 pr-8 pl-2.5 text-compacto text-foreground shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
            :class="valor === '' ? 'text-muted-foreground' : ''"
        >
            <option value="">{{ textoTodos }}</option>
            <option
                v-for="opcion in opciones"
                :key="opcion.valor"
                :value="opcion.valor"
            >
                {{ opcion.etiqueta }}
            </option>
        </select>
        <ChevronDown
            class="pointer-events-none absolute top-1/2 right-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
            aria-hidden="true"
        />
    </div>
</template>
