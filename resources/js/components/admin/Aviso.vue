<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';
import { CircleAlert, Info, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        tono?: 'info' | 'advertencia' | 'peligro';
        titulo?: string;
    }>(),
    {
        tono: 'info',
        titulo: undefined,
    },
);

defineSlots<{
    default?: () => unknown;
}>();

const estilos: Record<
    'info' | 'advertencia' | 'peligro',
    { clase: string; icono: LucideIcon }
> = {
    info: {
        clase: 'border-info/25 bg-info-subtle text-info-foreground',
        icono: Info,
    },
    advertencia: {
        clase: 'border-warning/30 bg-warning-subtle text-warning-foreground',
        icono: TriangleAlert,
    },
    peligro: {
        clase: 'border-danger/25 bg-danger-subtle text-danger-foreground',
        icono: CircleAlert,
    },
};

const estilo = computed(() => estilos[props.tono]);
</script>

<template>
    <div
        class="flex gap-2.5 rounded-md border px-3 py-2.5 text-compacto"
        :class="estilo.clase"
        :role="tono === 'peligro' ? 'alert' : 'status'"
    >
        <component
            :is="estilo.icono"
            class="mt-0.5 size-4 shrink-0"
            aria-hidden="true"
        />
        <div class="min-w-0 space-y-0.5">
            <p v-if="titulo" class="font-medium">{{ titulo }}</p>
            <div class="text-foreground/80"><slot /></div>
        </div>
    </div>
</template>
