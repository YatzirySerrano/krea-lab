<script setup lang="ts">
import { computed, ref } from 'vue';
import { useGsap } from '@/composables/useGsap';

/**
 * Capas de impresión: bandas delgadas que se depositan como capas de filamento
 * (scaleX 0 → 1, orígenes alternados, 0.9 s, escalonado 0.28 s, power2.inOut).
 * Decorativo (aria-hidden). Sin JavaScript o con movimiento reducido las bandas
 * se muestran completas.
 */
const props = withDefaults(
    defineProps<{
        capas?: number;
        /** Altura de cada banda en px. */
        grosor?: number;
    }>(),
    { capas: 6, grosor: 6 },
);

const raiz = ref<HTMLElement | null>(null);

/** Alterna los tonos de marca (tokens, no colores literales). */
const tonos = ['bg-turquesa', 'bg-agua', 'bg-crema', 'bg-verde-profundo'];

const bandas = computed(() =>
    Array.from({ length: Math.max(1, props.capas) }, (_, indice) => ({
        tono: tonos[indice % tonos.length],
        izquierda: indice % 2 === 0,
        // Anchos irregulares, como capas de distintas piezas.
        ancho: 100 - ((indice * 37) % 45),
    })),
);

useGsap(raiz, ({ gsap, raiz: elemento }) => {
    const elementos = elemento.querySelectorAll<HTMLElement>('[data-banda]');

    gsap.fromTo(
        elementos,
        { scaleX: 0 },
        {
            scaleX: 1,
            duration: 0.9,
            stagger: 0.28,
            ease: 'power2.inOut',
            scrollTrigger: { trigger: elemento, start: 'top 85%', once: true },
        },
    );
});
</script>

<template>
    <div
        ref="raiz"
        class="flex flex-col gap-1.5 overflow-hidden"
        aria-hidden="true"
        data-capas-impresion
    >
        <div
            v-for="(banda, indice) in bandas"
            :key="indice"
            data-banda
            :class="[
                banda.tono,
                banda.izquierda ? 'origin-left' : 'ml-auto origin-right',
            ]"
            :style="{ height: `${grosor}px`, width: `${banda.ancho}%` }"
        />
    </div>
</template>
