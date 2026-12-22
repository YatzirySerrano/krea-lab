<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Llamado a la acción editorial de la tienda con efecto magnético (solo escritorio
 * con puntero fino y sin movimiento reducido; ver `v-magnetico`).
 *
 * Toma los colores de la superficie de sección (`.superficie-*`); fuera de una usa
 * los valores por omisión de `--sup-*` (lienzo de la tienda, definidos en :root). No usar en formularios, checkout, ERP ni para eliminar.
 */
const props = withDefaults(
    defineProps<{
        href?: string | null;
        variante?: 'primario' | 'secundario';
        /** Enlace externo (abre con <a>, no con Inertia). */
        externo?: boolean;
        magnetico?: boolean;
        /** Intensidad del magnetismo (0.1–0.2). */
        intensidad?: number;
        type?: 'button' | 'submit';
    }>(),
    {
        href: null,
        variante: 'primario',
        externo: false,
        magnetico: true,
        intensidad: 0.15,
        type: 'button',
    },
);

const esExterno = computed(
    () => props.externo || /^(https?:|mailto:|tel:)/.test(props.href ?? ''),
);

const clases = computed(() => [
    'group/boton inline-flex min-h-12 items-center justify-center gap-2 rounded-md px-6 text-base font-medium outline-none transition-[background-color,color,border-color] duration-(--duracion-micro) ease-marca focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-offset-sup-fondo',
    props.variante === 'primario'
        ? 'bg-sup-boton text-sup-boton-texto hover:bg-sup-acento hover:text-sup-fondo focus-visible:ring-sup-acento'
        : 'border border-current/30 text-sup-texto hover:border-sup-acento hover:text-sup-acento focus-visible:ring-sup-acento',
]);
</script>

<template>
    <span
        v-magnetico="magnetico ? intensidad : false"
        class="inline-flex"
        data-boton-magnetico
    >
        <a v-if="href && esExterno" :href="href" :class="clases" rel="noopener">
            <slot />
        </a>
        <Link v-else-if="href" :href="href" :class="clases">
            <slot />
        </Link>
        <button v-else :type="type" :class="clases">
            <slot />
        </button>
    </span>
</template>
