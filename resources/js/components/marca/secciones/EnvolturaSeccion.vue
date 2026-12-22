<script setup lang="ts">
import type { SeccionContenido } from '@/types/contenido';

/**
 * Contenedor común de las secciones del CMS: superficie de color, ancla y
 * atributos de depuración. El espaciado vertical lo decide cada sección.
 */
withDefaults(
    defineProps<{
        seccion: Pick<
            SeccionContenido,
            'id' | 'tipo' | 'variante' | 'ancla' | 'superficie'
        >;
        etiqueta?: 'section' | 'div';
        /** id del titular para `aria-labelledby`. */
        tituloId?: string | null;
    }>(),
    { etiqueta: 'section', tituloId: null },
);
</script>

<template>
    <component
        :is="etiqueta"
        :id="seccion.ancla ?? undefined"
        :class="`superficie-${seccion.superficie}`"
        class="relative"
        :aria-labelledby="tituloId ?? undefined"
        :data-seccion="seccion.tipo"
        :data-variante="seccion.variante"
    >
        <slot />
    </component>
</template>
