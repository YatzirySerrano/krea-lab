<script setup lang="ts">
import { computed } from 'vue';
import type { Medio } from '@/types/contenido';

/**
 * Imagen o video del contrato `Medio`, con `srcset`, dimensiones y punto focal.
 *
 * - `prioridad`: imagen principal visible al cargar (LCP) → `loading="eager"` + `fetchpriority="high"`.
 *   Úsala en una sola imagen por página.
 * - `carga`: por omisión `lazy` (salvo `prioridad`).
 * - `ancho`/`alto` del medio reservan la proporción; el contenedor debe fijar `aspect-*` para evitar CLS.
 */
const props = withDefaults(
    defineProps<{
        medio: Medio;
        sizes?: string;
        carga?: 'lazy' | 'eager';
        prioridad?: boolean;
        clase?: string;
        mostrarCredito?: boolean;
    }>(),
    {
        sizes: '100vw',
        carga: 'lazy',
        prioridad: false,
        clase: '',
        mostrarCredito: true,
    },
);

const posicion = computed(
    () => `${props.medio.focal.x}% ${props.medio.focal.y}%`,
);
const modoCarga = computed(() => (props.prioridad ? 'eager' : props.carga));
</script>

<template>
    <figure class="contents">
        <img
            v-if="medio.tipo === 'imagen'"
            :src="medio.url"
            :srcset="medio.srcset ?? undefined"
            :sizes="medio.srcset ? sizes : undefined"
            :width="medio.ancho ?? undefined"
            :height="medio.alto ?? undefined"
            :alt="medio.alt"
            :loading="modoCarga"
            :fetchpriority="prioridad ? 'high' : undefined"
            :decoding="prioridad ? 'sync' : 'async'"
            :class="['object-cover', clase]"
            :style="{ objectPosition: posicion }"
        />
        <video
            v-else
            :src="medio.url"
            :poster="medio.poster ?? undefined"
            :aria-label="medio.alt || undefined"
            :width="medio.ancho ?? undefined"
            :height="medio.alto ?? undefined"
            controls
            playsinline
            preload="metadata"
            :class="['object-cover', clase]"
            :style="{ objectPosition: posicion }"
        />
        <figcaption
            v-if="mostrarCredito && medio.credito"
            class="mt-1 text-xs text-muted-foreground"
        >
            {{ medio.credito }}
        </figcaption>
    </figure>
</template>
