<script setup lang="ts">
import { ref } from 'vue';
import { useGsap } from '@/composables/useGsap';

/**
 * Barrido láser: una línea turquesa recorre verticalmente el contenido (1.8 s) una
 * sola vez al entrar al viewport. Solo para medios que representan grabado láser
 * (`barridoLaser` del CMS). Decorativo: el contenido del slot nunca se oculta.
 */
const props = withDefaults(defineProps<{ activo?: boolean }>(), {
    activo: true,
});

const raiz = ref<HTMLElement | null>(null);
const linea = ref<HTMLElement | null>(null);

useGsap(raiz, ({ gsap, raiz: elemento }) => {
    if (!props.activo || !linea.value) {
        return;
    }

    const tl = gsap.timeline({
        scrollTrigger: { trigger: elemento, start: 'top 70%', once: true },
    });

    tl.set(linea.value, { y: 0, autoAlpha: 0 })
        .to(linea.value, { autoAlpha: 1, duration: 0.2, ease: 'none' })
        .to(
            linea.value,
            {
                y: () => elemento.offsetHeight,
                duration: 1.8,
                ease: 'power1.inOut',
            },
            0,
        )
        .to(linea.value, { autoAlpha: 0, duration: 0.3, ease: 'none' }, 1.5);
});
</script>

<template>
    <div ref="raiz" class="relative">
        <slot />
        <div
            v-if="activo"
            ref="linea"
            class="pointer-events-none invisible absolute inset-x-0 top-0 h-0.5 bg-turquesa will-change-transform"
            aria-hidden="true"
            data-barrido-laser
        >
            <div class="absolute inset-x-0 top-full h-6 bg-turquesa/15" />
        </div>
    </div>
</template>
