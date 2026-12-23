<script setup lang="ts">
import { computed, ref } from 'vue';
import FotoEditorial from '@/components/marca/FotoEditorial.vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import { useGsap } from '@/composables/useGsap';
import type { SeccionManifiesto } from '@/types/contenido';

/**
 * Manifiesto: las palabras pasan de opacidad 0.18 a 1 ligadas al desplazamiento
 * (scrub), con fijado breve opcional en escritorio (`efectos.fijar`). En móvil,
 * con movimiento reducido o sin JS el texto es estático y totalmente legible.
 * El medio va en su propia columna: nunca se superpone a las palabras.
 */
const props = defineProps<{ seccion: SeccionManifiesto }>();

const raiz = ref<HTMLElement | null>(null);
const texto = ref<HTMLElement | null>(null);

const palabras = computed(() =>
    props.seccion.datos.texto.split(/\s+/).filter((palabra) => palabra !== ''),
);
const conMedio = computed(() => props.seccion.datos.medio !== null);

useGsap(raiz, ({ gsap, raiz: elemento, escritorio }) => {
    if (!escritorio || !texto.value) {
        return;
    }

    const spans = texto.value.querySelectorAll<HTMLElement>('[data-palabra]');
    const fijar = props.seccion.efectos.fijar === true;

    gsap.fromTo(
        spans,
        { opacity: 0.18 },
        {
            opacity: 1,
            ease: 'none',
            stagger: 0.1,
            scrollTrigger: {
                trigger: elemento,
                start: fijar ? 'top top' : 'top 75%',
                end: fijar ? '+=80%' : 'bottom 60%',
                scrub: 0.6,
                pin: fijar ? elemento : false,
            },
        },
    );
});
</script>

<template>
    <EnvolturaSeccion :seccion="seccion">
        <div
            ref="raiz"
            class="contenedor-tienda grid items-center gap-10 py-24 lg:min-h-[80svh] lg:grid-cols-12 lg:gap-6 lg:py-28"
        >
            <p
                ref="texto"
                class="font-display text-[clamp(1.75rem,1.1rem+2.6vw,3.75rem)] leading-[1.12] font-semibold tracking-[-0.02em] text-balance"
                :class="conMedio ? 'lg:col-span-8' : 'lg:col-span-11'"
            >
                <template v-for="(palabra, indice) in palabras" :key="indice">
                    <span data-palabra>{{ palabra }}</span
                    >{{ indice < palabras.length - 1 ? ' ' : '' }}
                </template>
            </p>
            <div
                v-if="seccion.datos.medio"
                class="lg:col-span-3 lg:col-start-10"
            >
                <FotoEditorial
                    :medio="seccion.datos.medio"
                    relacion="3/4"
                    sizes="(min-width: 1024px) 25vw, 100vw"
                    :parallax="seccion.efectos.parallax"
                    :revelar="seccion.efectos.revelado"
                />
            </div>
        </div>
    </EnvolturaSeccion>
</template>
