<script setup lang="ts">
import { computed } from 'vue';

/**
 * Titular con revelado por palabras (o líneas) enmascaradas y escalonadas.
 *
 * Accesible: el encabezado semántico conserva el texto completo en un nodo
 * visualmente oculto; los fragmentos animados son `aria-hidden`. Los spans se
 * generan en el template a partir del string (no se muta el DOM de Vue).
 */
const props = withDefaults(
    defineProps<{
        texto: string;
        etiqueta?: 'h1' | 'h2' | 'h3' | 'p';
        /** `palabras` o `lineas` (las líneas se separan con saltos de línea en el texto). */
        modo?: 'palabras' | 'lineas';
        /** Intervalo entre fragmentos en ms (40–80). */
        escalon?: number;
        retraso?: number;
        /** false = sin animación (texto estático). */
        animar?: boolean;
    }>(),
    {
        etiqueta: 'h2',
        modo: 'palabras',
        escalon: 60,
        retraso: 0,
        animar: true,
    },
);

const fragmentos = computed(() => {
    if (props.modo === 'lineas') {
        return props.texto
            .split(/\r?\n/)
            .map((linea) => linea.trim())
            .filter((linea) => linea !== '');
    }

    return props.texto.split(/\s+/).filter((palabra) => palabra !== '');
});

const escalonAcotado = computed(() =>
    Math.min(80, Math.max(40, props.escalon)),
);
</script>

<template>
    <component
        :is="etiqueta"
        v-reveal:titulo="animar ? { retraso, escalon: escalonAcotado } : false"
        class="titulo-revelado"
    >
        <span class="sr-only">{{ texto }}</span>
        <span aria-hidden="true" :class="modo === 'lineas' ? 'block' : ''">
            <template v-for="(fragmento, indice) in fragmentos" :key="indice">
                <span
                    class="-mb-[0.12em] inline-block max-w-full overflow-hidden pb-[0.12em] align-top"
                    :class="modo === 'lineas' ? 'block' : ''"
                    ><span
                        class="titulo-revelado__palabra inline-block max-w-full will-change-transform"
                        :style="{ '--indice': indice }"
                        >{{ fragmento }}</span
                    ></span
                >{{
                    modo === 'palabras' && indice < fragmentos.length - 1
                        ? ' '
                        : ''
                }}
            </template>
        </span>
    </component>
</template>
