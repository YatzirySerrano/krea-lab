<script setup lang="ts">
import { formatearCentavos } from '@/components/catalogo/importes';

/**
 * Precio de venta. Sin precio se muestra «Sujeto a cotización», nunca $0.
 */
withDefaults(
    defineProps<{
        precioCentavos: number | null;
        precioAnteriorCentavos?: number | null;
        desde?: boolean;
        tamano?: 'normal' | 'grande';
    }>(),
    { precioAnteriorCentavos: null, desde: false, tamano: 'normal' },
);
</script>

<template>
    <p
        class="flex flex-wrap items-baseline gap-x-2"
        :class="tamano === 'grande' ? 'text-2xl' : 'text-sm'"
    >
        <template v-if="precioCentavos !== null">
            <span v-if="desde" class="text-xs text-muted-foreground"
                >Desde</span
            >
            <span class="font-semibold text-foreground tabular-nums">
                {{ formatearCentavos(precioCentavos) }}
            </span>
            <s
                v-if="precioAnteriorCentavos"
                class="text-xs text-muted-foreground tabular-nums"
                :aria-label="`Precio anterior ${formatearCentavos(precioAnteriorCentavos)}`"
            >
                {{ formatearCentavos(precioAnteriorCentavos) }}
            </s>
        </template>
        <span v-else class="font-medium text-foreground">
            Sujeto a cotización
        </span>
    </p>
</template>
