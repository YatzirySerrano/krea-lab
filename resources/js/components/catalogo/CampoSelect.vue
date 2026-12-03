<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import type { OpcionSelector } from '@/types';

/**
 * Select nativo compacto para formularios (valor vacío = sin selección).
 */
withDefaults(
    defineProps<{
        opciones: OpcionSelector[];
        id?: string;
        textoVacio?: string | null;
        invalido?: boolean;
        describedBy?: string;
        disabled?: boolean;
        name?: string;
    }>(),
    {
        id: undefined,
        textoVacio: null,
        invalido: false,
        describedBy: undefined,
        disabled: false,
        name: undefined,
    },
);

const valor = defineModel<string>({ default: '' });
</script>

<template>
    <div class="relative">
        <select
            :id="id"
            v-model="valor"
            :name="name"
            :disabled="disabled"
            :aria-invalid="invalido || undefined"
            :aria-describedby="describedBy"
            class="h-8 w-full appearance-none rounded-md border border-input bg-transparent py-0 pr-8 pl-2.5 text-compacto text-foreground shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive dark:bg-input/30"
        >
            <option v-if="textoVacio !== null" value="">
                {{ textoVacio }}
            </option>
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
