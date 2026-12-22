<script setup lang="ts">
import { computed } from 'vue';
import type { Medio } from '@/types/contenido';

/**
 * Imagen o video del contrato `Medio`, con `srcset`, dimensiones y punto focal.
 */
const props = withDefaults(
    defineProps<{
        medio: Medio;
        sizes?: string;
        carga?: 'lazy' | 'eager';
        clase?: string;
    }>(),
    { sizes: '100vw', carga: 'lazy', clase: '' },
);

const posicion = computed(
    () => `${props.medio.focal.x}% ${props.medio.focal.y}%`,
);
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
            :loading="carga"
            decoding="async"
            :class="['object-cover', clase]"
            :style="{ objectPosition: posicion }"
        />
        <video
            v-else
            :src="medio.url"
            :poster="medio.poster ?? undefined"
            :aria-label="medio.alt || undefined"
            controls
            playsinline
            preload="metadata"
            :class="['object-cover', clase]"
            :style="{ objectPosition: posicion }"
        />
        <figcaption
            v-if="medio.credito"
            class="mt-1 text-xs text-muted-foreground"
        >
            {{ medio.credito }}
        </figcaption>
    </figure>
</template>
