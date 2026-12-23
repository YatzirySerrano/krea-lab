<script setup lang="ts">
import { ChevronLeft, ChevronRight, Pause, Play } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import FotoEditorial from '@/components/marca/FotoEditorial.vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import {
    esEscritorioPunteroFino,
    prefiereMovimientoReducido,
    useGsap,
} from '@/composables/useGsap';
import { desplazarA } from '@/composables/useSiteMotion';
import type { SeccionProceso } from '@/types/contenido';

/**
 * Proceso de fabricación por escenas (palabra, frase, medio).
 *
 * - `fijo` (escritorio con puntero fino, sin movimiento reducido, `efectos.fijar`
 *   distinto de false): la sección se fija; la ventana recortada se expande, el medio
 *   hace un zoom lento (1.02 → 1.14) y las escenas avanzan con el desplazamiento.
 * - `manual` (móvil, táctil, movimiento reducido o sin JS): escenas con controles
 *   anterior / pausa / siguiente y acceso directo; autoplay visible (6 s) que nunca
 *   secuestra el desplazamiento y se desactiva con movimiento reducido.
 */
const props = defineProps<{ seccion: SeccionProceso }>();

const DURACION_ESCENA = 6000;

const raiz = ref<HTMLElement | null>(null);
const mascara = ref<HTMLElement | null>(null);
const zoom = ref<HTMLElement | null>(null);
const activa = ref(0);
const modo = ref<'fijo' | 'manual'>('manual');
const pausado = ref(false);
const visible = ref(false);
const progresoFijo = ref(0);

const escenas = computed(() => props.seccion.datos.escenas);
const total = computed(() => escenas.value.length);
const escena = computed(() => escenas.value[activa.value] ?? null);
const tituloId = computed(() => `seccion-${props.seccion.id}-titulo`);

let disparador: {
    start: number;
    end: number;
} | null = null;

function irA(indice: number): void {
    const destino = (indice + total.value) % Math.max(1, total.value);

    if (modo.value === 'fijo' && disparador) {
        const { start, end } = disparador;

        desplazarA(start + ((destino + 0.5) / total.value) * (end - start), {
            desplazamiento: 0,
        });

        return;
    }

    activa.value = destino;
}

function alternarPausa(): void {
    pausado.value = !pausado.value;
}

useGsap(raiz, ({ gsap, raiz: elemento }) => {
    if (modo.value !== 'fijo' || !mascara.value || !zoom.value) {
        return;
    }

    const tl = gsap.timeline({
        defaults: { ease: 'none' },
        scrollTrigger: {
            trigger: elemento,
            start: 'top top',
            end: () => `+=${Math.max(1, total.value) * 70}%`,
            pin: true,
            scrub: 0.6,
            invalidateOnRefresh: true,
            onRefresh: (estado) => {
                disparador = { start: estado.start, end: estado.end };
            },
            onUpdate: (estado) => {
                disparador = { start: estado.start, end: estado.end };
                progresoFijo.value = estado.progress;
                activa.value = Math.min(
                    total.value - 1,
                    Math.floor(estado.progress * total.value),
                );
            },
        },
    });

    tl.fromTo(
        mascara.value,
        { clipPath: 'inset(14% 16% 14% 16% round 6px)' },
        { clipPath: 'inset(0% 0% 0% 0% round 0px)', duration: 0.3 },
        0,
    ).fromTo(zoom.value, { scale: 1.02 }, { scale: 1.14, duration: 1 }, 0);
});

let temporizador: ReturnType<typeof setTimeout> | null = null;
let observador: IntersectionObserver | null = null;

function programar(): void {
    if (temporizador !== null) {
        clearTimeout(temporizador);
        temporizador = null;
    }

    if (
        modo.value !== 'manual' ||
        pausado.value ||
        !visible.value ||
        total.value < 2
    ) {
        return;
    }

    temporizador = setTimeout(() => {
        activa.value = (activa.value + 1) % total.value;
    }, DURACION_ESCENA);
}

watch([activa, pausado, visible, modo], programar);

onMounted(() => {
    const reducido = prefiereMovimientoReducido();

    modo.value =
        esEscritorioPunteroFino() &&
        !reducido &&
        props.seccion.efectos.fijar !== false &&
        total.value > 1
            ? 'fijo'
            : 'manual';
    pausado.value = reducido;

    if (raiz.value && 'IntersectionObserver' in window) {
        observador = new IntersectionObserver(
            ([entrada]) => {
                visible.value = entrada?.isIntersecting ?? false;
            },
            { threshold: 0.35 },
        );
        observador.observe(raiz.value);
    }
});

onBeforeUnmount(() => {
    if (temporizador !== null) {
        clearTimeout(temporizador);
    }

    observador?.disconnect();
});
</script>

<template>
    <EnvolturaSeccion :seccion="seccion" :titulo-id="tituloId">
        <div
            ref="raiz"
            class="overflow-hidden"
            :class="modo === 'fijo' ? 'h-svh' : ''"
            :data-modo="modo"
            data-proceso
        >
            <div
                class="contenedor-tienda grid h-full gap-8 py-16 lg:grid-cols-12 lg:items-center lg:gap-6"
                :class="
                    modo === 'fijo'
                        ? 'lg:py-[calc(var(--altura-encabezado)+1.5rem)]'
                        : 'lg:py-28'
                "
            >
                <div class="flex flex-col gap-8 lg:col-span-4">
                    <h2
                        :id="tituloId"
                        class="text-tecnico font-medium text-sup-texto-2"
                        :class="seccion.datos.titulo ? '' : 'sr-only'"
                    >
                        {{ seccion.datos.titulo ?? 'Proceso' }}
                    </h2>

                    <div
                        v-if="escena"
                        class="flex min-h-[11rem] flex-col gap-4 lg:min-h-[15rem]"
                        :aria-live="
                            modo === 'manual' && pausado ? 'polite' : 'off'
                        "
                    >
                        <div class="overflow-hidden pb-[0.1em]">
                            <Transition
                                mode="out-in"
                                enter-active-class="transition-[translate,opacity] duration-500 ease-marca"
                                enter-from-class="translate-y-full opacity-0"
                                leave-active-class="transition-[translate,opacity] duration-200 ease-in"
                                leave-to-class="-translate-y-1/2 opacity-0"
                            >
                                <p
                                    :key="escena.id"
                                    class="font-display text-[clamp(2.5rem,1.2rem+3.4vw,4.75rem)] leading-none font-bold tracking-[-0.035em] [overflow-wrap:anywhere]"
                                >
                                    {{ escena.palabra }}
                                </p>
                            </Transition>
                        </div>
                        <Transition
                            mode="out-in"
                            enter-active-class="transition-opacity duration-500 delay-100"
                            enter-from-class="opacity-0"
                            leave-active-class="transition-opacity duration-150"
                            leave-to-class="opacity-0"
                        >
                            <p
                                :key="escena.id"
                                class="max-w-sm text-comercial text-sup-texto-2"
                            >
                                {{ escena.frase }}
                            </p>
                        </Transition>
                    </div>

                    <div class="flex flex-col gap-4">
                        <ol
                            class="flex flex-wrap gap-x-5 gap-y-1"
                            aria-label="Escenas"
                        >
                            <li
                                v-for="(item, indice) in escenas"
                                :key="item.id"
                            >
                                <button
                                    type="button"
                                    class="relative inline-flex min-h-11 items-center text-sm outline-none focus-visible:underline"
                                    :class="
                                        indice === activa
                                            ? 'text-sup-texto'
                                            : 'text-sup-texto-2 hover:text-sup-texto'
                                    "
                                    :aria-current="
                                        indice === activa ? 'step' : undefined
                                    "
                                    @click="irA(indice)"
                                >
                                    {{ item.palabra }}
                                    <span
                                        class="absolute inset-x-0 bottom-2 h-px origin-left bg-sup-acento transition-transform duration-(--duracion-lenta)"
                                        :class="
                                            indice === activa
                                                ? 'scale-x-100'
                                                : 'scale-x-0'
                                        "
                                        aria-hidden="true"
                                    />
                                </button>
                            </li>
                        </ol>

                        <div
                            v-if="modo === 'fijo'"
                            class="h-px w-full bg-sup-borde"
                            aria-hidden="true"
                        >
                            <div
                                class="h-full origin-left bg-sup-acento"
                                :style="{
                                    transform: `scaleX(${progresoFijo})`,
                                }"
                            />
                        </div>

                        <div
                            v-else-if="total > 1"
                            class="flex items-center gap-2"
                        >
                            <button
                                type="button"
                                class="inline-flex size-11 items-center justify-center rounded-md border border-sup-borde outline-none hover:border-sup-acento focus-visible:ring-2 focus-visible:ring-sup-acento"
                                aria-label="Escena anterior"
                                @click="irA(activa - 1)"
                            >
                                <ChevronLeft
                                    class="size-5"
                                    aria-hidden="true"
                                />
                            </button>
                            <button
                                type="button"
                                class="inline-flex size-11 items-center justify-center rounded-md border border-sup-borde outline-none hover:border-sup-acento focus-visible:ring-2 focus-visible:ring-sup-acento"
                                :aria-label="
                                    pausado
                                        ? 'Reproducir escenas'
                                        : 'Pausar escenas'
                                "
                                :aria-pressed="pausado"
                                @click="alternarPausa"
                            >
                                <Play
                                    v-if="pausado"
                                    class="size-5"
                                    aria-hidden="true"
                                />
                                <Pause
                                    v-else
                                    class="size-5"
                                    aria-hidden="true"
                                />
                            </button>
                            <button
                                type="button"
                                class="inline-flex size-11 items-center justify-center rounded-md border border-sup-borde outline-none hover:border-sup-acento focus-visible:ring-2 focus-visible:ring-sup-acento"
                                aria-label="Escena siguiente"
                                @click="irA(activa + 1)"
                            >
                                <ChevronRight
                                    class="size-5"
                                    aria-hidden="true"
                                />
                            </button>
                            <div
                                class="ml-2 h-px flex-1 bg-sup-borde"
                                aria-hidden="true"
                            >
                                <div
                                    :key="`${activa}-${pausado}`"
                                    class="proceso-temporizador h-full origin-left bg-sup-acento"
                                    :class="
                                        pausado || !visible ? 'scale-x-0' : ''
                                    "
                                    :style="{
                                        animationDuration: `${DURACION_ESCENA}ms`,
                                    }"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="lg:col-span-8">
                    <div
                        ref="mascara"
                        class="relative aspect-[4/3] overflow-hidden bg-sup-texto/5 lg:aspect-auto lg:h-[min(72svh,46rem)]"
                    >
                        <div
                            ref="zoom"
                            class="absolute inset-0 will-change-transform"
                        >
                            <div
                                v-for="(item, indice) in escenas"
                                :key="item.id"
                                class="absolute inset-0 transition-opacity duration-700 ease-marca"
                                :class="
                                    indice === activa
                                        ? 'opacity-100'
                                        : 'opacity-0'
                                "
                                :aria-hidden="
                                    indice === activa ? undefined : 'true'
                                "
                            >
                                <FotoEditorial
                                    v-if="item.medio"
                                    :medio="item.medio"
                                    relacion="auto"
                                    class="size-full [&>div]:h-full"
                                    sizes="(min-width: 1024px) 66vw, 100vw"
                                    :revelar="false"
                                    :mostrar-credito="false"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </EnvolturaSeccion>
</template>

<style scoped>
.proceso-temporizador:not(.scale-x-0) {
    animation-name: proceso-avance;
    animation-timing-function: linear;
    animation-fill-mode: forwards;
}

@keyframes proceso-avance {
    from {
        transform: scaleX(0);
    }

    to {
        transform: scaleX(1);
    }
}
</style>
