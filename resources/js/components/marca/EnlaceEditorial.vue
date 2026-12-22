<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { esEnlaceExterno } from '@/components/marca/formato';
import type { Enlace } from '@/types/contenido';

/** Enlace de texto editorial (subrayado fino que crece al pasar el puntero). */
const props = defineProps<{ enlace: Enlace }>();

const externo = computed(() => esEnlaceExterno(props.enlace.url));
const clase =
    'group/enlace inline-flex min-h-11 items-center gap-2 text-base font-medium text-sup-acento outline-none focus-visible:underline';
</script>

<template>
    <a v-if="externo" :href="enlace.url" :class="clase" rel="noopener">
        <span
            class="bg-[linear-gradient(currentColor,currentColor)] bg-[length:100%_1px] bg-bottom bg-no-repeat pb-0.5 transition-[background-size] duration-(--duracion-lenta) ease-marca group-hover/enlace:bg-[length:0%_1px] group-hover/enlace:bg-right"
            >{{ enlace.texto }}</span
        >
    </a>
    <Link v-else :href="enlace.url" :class="clase">
        <span
            class="bg-[linear-gradient(currentColor,currentColor)] bg-[length:100%_1px] bg-bottom bg-no-repeat pb-0.5 transition-[background-size] duration-(--duracion-lenta) ease-marca group-hover/enlace:bg-[length:0%_1px] group-hover/enlace:bg-right"
            >{{ enlace.texto }}</span
        >
    </Link>
</template>
