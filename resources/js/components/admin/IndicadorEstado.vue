<script setup lang="ts">
import { computed } from 'vue';
import type { TonoSemantico } from '@/types';

const props = withDefaults(
    defineProps<{
        etiqueta: string;
        tono?: TonoSemantico;
    }>(),
    {
        tono: 'neutro',
    },
);

const clasesPunto: Record<TonoSemantico, string> = {
    neutro: 'bg-muted-foreground/60',
    exito: 'bg-success',
    advertencia: 'bg-warning',
    peligro: 'bg-danger',
    info: 'bg-info',
};

const clasePunto = computed(() => clasesPunto[props.tono]);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 text-compacto whitespace-nowrap text-foreground"
        :data-tono="tono"
    >
        <span
            class="size-1.5 shrink-0 rounded-full"
            :class="clasePunto"
            aria-hidden="true"
        />
        {{ etiqueta }}
    </span>
</template>
