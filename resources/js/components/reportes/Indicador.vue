<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import type { Comparacion } from '@/types/reportes';

/**
 * Cifra del tablero con su comparación contra el periodo anterior, en texto
 * (sin color como único portador de significado ni gráficas decorativas).
 */
const props = withDefaults(
    defineProps<{
        titulo: string;
        valor: string;
        comparacion?: Comparacion | null;
        detalle?: string | null;
        href?: string | null;
    }>(),
    { comparacion: null, detalle: null, href: null },
);

const textoComparacion = computed(() => {
    const comparacion = props.comparacion;

    if (!comparacion) {
        return null;
    }

    const anterior = `Anterior: ${formatearCentavos(comparacion.anterior)}`;

    if (comparacion.variacion_porcentaje === null) {
        return comparacion.anterior === 0 && comparacion.actual !== 0
            ? `${anterior} · sin base de comparación`
            : anterior;
    }

    const signo = comparacion.variacion_porcentaje.startsWith('-') ? '' : '+';

    return `${anterior} · ${signo}${comparacion.variacion_porcentaje} %`;
});
</script>

<template>
    <div class="min-w-0">
        <dt class="text-xs text-muted-foreground">
            <Link v-if="href" :href="href" class="hover:underline">{{
                titulo
            }}</Link>
            <template v-else>{{ titulo }}</template>
        </dt>
        <dd class="text-base font-medium tabular-nums" data-numerico>
            {{ valor }}
        </dd>
        <dd
            v-if="textoComparacion || detalle"
            class="text-xs text-muted-foreground tabular-nums"
        >
            {{ textoComparacion ?? detalle }}
        </dd>
    </div>
</template>
