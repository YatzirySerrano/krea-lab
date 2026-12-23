<script setup lang="ts">
import { computed, ref } from 'vue';
import { useGsap } from '@/composables/useGsap';

/**
 * Capas de impresión: bandas que se depositan como capas de filamento
 * (scaleX 0 → 1, orígenes alternados, 0.9 s, escalonado 0.28 s, power2.inOut).
 *
 * - Por omisión: bandas delgadas de tonos de marca con anchos irregulares (separador).
 * - `puente`: transición entre capítulos. Las bandas toman el fondo de la superficie
 *   que las envuelve (`bg-sup-fondo`, normalmente la del capítulo siguiente), ocupan
 *   todo el ancho y engrosan hacia abajo hasta fundirse con él: el capítulo siguiente
 *   «se imprime» sobre el anterior.
 *
 * Decorativo (aria-hidden). Sin JavaScript o con movimiento reducido las bandas se
 * muestran completas.
 */
const props = withDefaults(
    defineProps<{
        capas?: number;
        /** Altura de cada banda en px (en `puente`, la de la primera). */
        grosor?: number;
        puente?: boolean;
    }>(),
    { capas: 6, grosor: 6, puente: false },
);

const raiz = ref<HTMLElement | null>(null);

/** Alterna los tonos de marca (tokens, no colores literales). */
const tonos = ['bg-turquesa', 'bg-agua', 'bg-crema', 'bg-verde-profundo'];

const bandas = computed(() =>
    Array.from({ length: Math.max(1, props.capas) }, (_, indice) => ({
        tono: props.puente ? 'bg-sup-fondo' : tonos[indice % tonos.length],
        izquierda: indice % 2 === 0,
        // Anchos irregulares, como capas de distintas piezas; en puente, todo el ancho.
        ancho: props.puente ? 100 : 100 - ((indice * 37) % 45),
        // En puente cada capa es más gruesa que la anterior (2, 3, 5, 8…× el grosor base).
        alto: props.puente
            ? Math.round(props.grosor * (1 + indice * indice * 0.45))
            : props.grosor,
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
        class="flex flex-col overflow-hidden"
        :class="puente ? 'gap-[3px]' : 'gap-1.5'"
        aria-hidden="true"
        data-capas-impresion
        :data-puente="puente ? '' : undefined"
    >
        <div
            v-for="(banda, indice) in bandas"
            :key="indice"
            data-banda
            :class="[
                banda.tono,
                banda.izquierda ? 'origin-left' : 'ml-auto origin-right',
            ]"
            :style="{ height: `${banda.alto}px`, width: `${banda.ancho}%` }"
        />
    </div>
</template>
