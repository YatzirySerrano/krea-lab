<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { prefiereMovimientoReducido, useGsap } from '@/composables/useGsap';
import type { Medio } from '@/types/contenido';

/**
 * Imagen o video editorial administrado desde el ERP.
 *
 * - Reserva el espacio con `relacion` (o ancho/alto del medio) para evitar saltos.
 * - `prioridad`: carga inmediata y `fetchpriority=high` (solo el hero); el resto es lazy.
 * - `parallax`: desplazamiento sutil con ScrollTrigger en una capa interna separada
 *   del revelado (escritorio ±6 % / escala 1.14; móvil ±3.5 % / 1.08). Se desactiva con
 *   movimiento reducido o si un ancestro tiene `data-sin-parallax`.
 * - Video: muted + playsinline, con póster; se pausa fuera del viewport.
 */
const props = withDefaults(
    defineProps<{
        medio: Medio;
        sizes?: string;
        /** Relación de aspecto CSS, p. ej. `4/5` o `16/9`. */
        relacion?: string | null;
        prioridad?: boolean;
        parallax?: boolean;
        /** Revelado con máscara al entrar al viewport. */
        revelar?: boolean;
        ajuste?: 'cover' | 'contain';
        /** Muestra el crédito/licencia bajo el medio si existe. */
        mostrarCredito?: boolean;
    }>(),
    {
        sizes: '100vw',
        relacion: null,
        prioridad: false,
        parallax: false,
        revelar: true,
        ajuste: 'cover',
        mostrarCredito: true,
    },
);

const figura = ref<HTMLElement | null>(null);
const capa = ref<HTMLElement | null>(null);
const video = ref<HTMLVideoElement | null>(null);
const cargada = ref(false);
const reducido = ref(false);

const relacionAspecto = computed(() => {
    if (props.relacion) {
        return props.relacion;
    }

    if (props.medio.ancho && props.medio.alto) {
        return `${props.medio.ancho}/${props.medio.alto}`;
    }

    return '4/3';
});

/**
 * `sizes` real: si la foto llena (cover) un marco más alto que ella, o crece con el parallax, se muestra más grande que
 * el ancho del marco; sin esta corrección el navegador elige una variante pequeña y la foto se ve borrosa.
 */
/** Proporción medida del marco cuando `relacion="auto"` (su tamaño lo decide el layout). */
const relacionMedida = ref<string | null>(null);

const sizesEfectivos = computed(() => {
    let factor = props.parallax ? 1.14 : 1;
    const [a, b] = (
        props.relacion === 'auto'
            ? (relacionMedida.value ?? '')
            : (props.relacion ?? '')
    )
        .split('/')
        .map(Number);

    if (
        props.ajuste === 'cover' &&
        a &&
        b &&
        props.medio.ancho &&
        props.medio.alto
    ) {
        factor *= Math.max(1, props.medio.ancho / props.medio.alto / (a / b));
    }

    if (factor <= 1.01) {
        return props.sizes;
    }

    const f = factor.toFixed(2);

    return props.sizes
        .split(',')
        .map((entrada) => {
            const partes = entrada.trim().match(/^(\(.*\)\s+)?(.+)$/);

            return partes
                ? `${partes[1] ?? ''}calc(${partes[2]} * ${f})`
                : entrada;
        })
        .join(', ');
});

const posicion = computed(
    () => `${props.medio.focal.x}% ${props.medio.focal.y}%`,
);

useGsap(figura, ({ gsap, raiz, escritorio }) => {
    if (!props.parallax || !capa.value || raiz.closest('[data-sin-parallax]')) {
        return;
    }

    const recorrido = escritorio ? 6 : 3.5;
    const escala = escritorio ? 1.14 : 1.08;

    gsap.fromTo(
        capa.value,
        { yPercent: -recorrido, scale: escala },
        {
            yPercent: recorrido,
            scale: escala,
            ease: 'none',
            scrollTrigger: {
                trigger: raiz,
                start: 'top bottom',
                end: 'bottom top',
                scrub: 0.55,
            },
        },
    );
});

let observador: IntersectionObserver | null = null;

function alCargar(): void {
    cargada.value = true;
}

onMounted(() => {
    reducido.value = prefiereMovimientoReducido();

    if (props.relacion === 'auto' && figura.value) {
        const { width, height } = figura.value.getBoundingClientRect();

        if (width > 0 && height > 0) {
            relacionMedida.value = `${Math.round(width)}/${Math.round(height)}`;
        }
    }

    const imagen = figura.value?.querySelector('img');

    if (imagen?.complete) {
        cargada.value = true;
    }

    if (video.value && 'IntersectionObserver' in window) {
        const elemento = video.value;

        observador = new IntersectionObserver(
            ([entrada]) => {
                if (entrada?.isIntersecting && !reducido.value) {
                    void elemento.play().catch(() => {});
                } else {
                    elemento.pause();
                }
            },
            { threshold: 0.15 },
        );
        observador.observe(elemento);
    }
});

onBeforeUnmount(() => {
    observador?.disconnect();
});
</script>

<template>
    <figure class="foto-editorial flex flex-col gap-2">
        <div
            ref="figura"
            v-reveal:image="revelar ? undefined : false"
            class="relative w-full overflow-hidden bg-marino/10"
            :style="{ aspectRatio: relacionAspecto }"
        >
            <div ref="capa" class="absolute inset-0 will-change-transform">
                <video
                    v-if="medio.tipo === 'video'"
                    ref="video"
                    class="size-full"
                    :class="
                        ajuste === 'cover' ? 'object-cover' : 'object-contain'
                    "
                    :style="{ objectPosition: posicion }"
                    :src="medio.url"
                    :poster="medio.poster ?? undefined"
                    :aria-label="medio.alt || undefined"
                    :aria-hidden="medio.alt ? undefined : 'true'"
                    :controls="reducido"
                    muted
                    loop
                    playsinline
                    preload="metadata"
                />
                <img
                    v-else
                    class="size-full transition-opacity duration-700 ease-marca"
                    :class="[
                        ajuste === 'cover' ? 'object-cover' : 'object-contain',
                        cargada || prioridad ? 'opacity-100' : 'opacity-0',
                    ]"
                    :style="{ objectPosition: posicion }"
                    :src="medio.url"
                    :srcset="medio.srcset ?? undefined"
                    :sizes="medio.srcset ? sizesEfectivos : undefined"
                    :width="medio.ancho ?? undefined"
                    :height="medio.alto ?? undefined"
                    :alt="medio.alt"
                    :loading="prioridad ? 'eager' : 'lazy'"
                    :fetchpriority="prioridad ? 'high' : 'auto'"
                    decoding="async"
                    @load="alCargar"
                    @error="alCargar"
                />
            </div>
        </div>
        <figcaption
            v-if="mostrarCredito && medio.credito"
            class="text-tecnico text-current/70"
        >
            {{ medio.credito }}
        </figcaption>
    </figure>
</template>
