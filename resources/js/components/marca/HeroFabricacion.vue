<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import BotonMagnetico from '@/components/marca/BotonMagnetico.vue';
import type { ControlEscena } from '@/components/marca/escena/escenaFabricacion';
import FotoEditorial from '@/components/marca/FotoEditorial.vue';
import TituloRevelado from '@/components/marca/TituloRevelado.vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import {
    esEscritorio,
    esEscritorioPunteroFino,
    leerToken,
    prefiereMovimientoReducido,
    useGsap,
} from '@/composables/useGsap';
import type { SeccionHero } from '@/types/contenido';

/**
 * Hero de fabricación: titular, eslogan y hasta dos CTA SIEMPRE visibles y
 * funcionales; detrás, una escena Three.js propia (pieza que se imprime capa por
 * capa) cargada dinámicamente.
 *
 * - Escritorio con puntero fino: sección fijada ~90 % del viewport; la cámara sigue
 *   al desplazamiento y la escena sale con un fundido.
 * - Móvil y tableta (sin `esEscritorio()`): `medioRespaldo`; three no se descarga.
 * - Sin WebGL, con movimiento reducido o `efectos.escena3d === false`: `medioRespaldo`.
 * - DPR ≤ 1.75, pausa fuera de pantalla y con la pestaña oculta, liberación total al desmontar.
 *
 * La página que lo usa como primera sección debería pedir `encabezadoTransparente` al layout.
 */
const props = defineProps<{ seccion: SeccionHero }>();

const raiz = ref<HTMLElement | null>(null);
const contenido = ref<HTMLElement | null>(null);
const escenario = ref<HTMLElement | null>(null);
const lienzo = ref<HTMLCanvasElement | null>(null);
const modoVisual = ref<'respaldo' | '3d' | 'ninguno'>(
    props.seccion.datos.medioRespaldo ? 'respaldo' : 'ninguno',
);
const escena = shallowRef<ControlEscena | null>(null);

const datos = computed(() => props.seccion.datos);
const tituloId = computed(() => `seccion-${props.seccion.id}-titulo`);

let visible = true;
let desmontado = false;
let observador: IntersectionObserver | null = null;

function actualizarReproduccion(): void {
    if (!escena.value) {
        return;
    }

    if (visible && !document.hidden) {
        escena.value.reanudar();
    } else {
        escena.value.pausar();
    }
}

function alMoverPuntero(evento: PointerEvent): void {
    const elemento = raiz.value;

    if (!elemento || !escena.value) {
        return;
    }

    const rect = elemento.getBoundingClientRect();
    escena.value.establecerPuntero(
        ((evento.clientX - rect.left) / rect.width) * 2 - 1,
        ((evento.clientY - rect.top) / rect.height) * 2 - 1,
    );
}

/** Comprobación previa y barata de WebGL para no pedir el chunk de three sin soporte. */
function hayWebgl(): boolean {
    try {
        const prueba = document.createElement('canvas');
        const contexto =
            prueba.getContext('webgl2') ?? prueba.getContext('webgl');

        contexto?.getExtension('WEBGL_lose_context')?.loseContext();

        return contexto !== null;
    } catch {
        return false;
    }
}

async function iniciarEscena(): Promise<void> {
    const reducido = prefiereMovimientoReducido();
    const escritorio = esEscritorio();
    const respaldo = datos.value.medioRespaldo;

    if (props.seccion.efectos.escena3d === false || reducido) {
        return;
    }

    // Rendimiento: three (~140 kB gzip) solo se descarga en escritorio y con WebGL disponible.
    // En móvil y tableta se usa `medioRespaldo` (o el fondo marino si no hay).
    if (!escritorio || !hayWebgl()) {
        return;
    }

    const modulo = await import('@/components/marca/escena/escenaFabricacion');

    if (desmontado || !modulo.webglDisponible()) {
        return;
    }

    modoVisual.value = '3d';
    await new Promise<void>((resolver) =>
        requestAnimationFrame(() => resolver()),
    );

    if (desmontado || !lienzo.value || !escenario.value) {
        return;
    }

    try {
        escena.value = modulo.crearEscenaFabricacion({
            lienzo: lienzo.value,
            contenedor: escenario.value,
            calidad: esEscritorioPunteroFino() ? 'alta' : 'baja',
            estatica: !escritorio,
            colores: {
                filamento: leerToken('--marca-turquesa', '#00dace'),
                acento: leerToken('--marca-agua', '#5ce5db'),
                caliente: leerToken('--marca-crema', '#fde8d5'),
                profundo: leerToken('--marca-marino-profundo', '#0a0e1a'),
                cama: leerToken('--marca-marino', '#111627'),
                luz: leerToken('--marca-crema', '#fde8d5'),
            },
        });
    } catch {
        modoVisual.value = respaldo ? 'respaldo' : 'ninguno';

        return;
    }

    actualizarReproduccion();
}

useGsap(raiz, ({ gsap, raiz: elemento, punteroFino }) => {
    if (!punteroFino || !contenido.value || !escenario.value) {
        return;
    }

    gsap.timeline({
        defaults: { ease: 'none' },
        scrollTrigger: {
            trigger: elemento,
            start: 'top top',
            end: '+=90%',
            pin: true,
            scrub: 0.6,
            onUpdate: (estado) => {
                escena.value?.establecerProgresoScroll(estado.progress);
            },
        },
    })
        .to(contenido.value, { yPercent: -8, opacity: 0.4, duration: 0.4 }, 0.6)
        .to(
            escenario.value,
            { opacity: 0.35, scale: 0.96, duration: 0.4 },
            0.6,
        );
});

function alCambiarVisibilidad(): void {
    actualizarReproduccion();
}

onMounted(() => {
    void iniciarEscena();

    if (raiz.value && 'IntersectionObserver' in window) {
        observador = new IntersectionObserver(([entrada]) => {
            visible = entrada?.isIntersecting ?? true;
            actualizarReproduccion();
        });
        observador.observe(raiz.value);
    }

    document.addEventListener('visibilitychange', alCambiarVisibilidad);
});

onBeforeUnmount(() => {
    desmontado = true;
    observador?.disconnect();
    document.removeEventListener('visibilitychange', alCambiarVisibilidad);
    escena.value?.destruir();
    escena.value = null;
});
</script>

<template>
    <EnvolturaSeccion :seccion="seccion" :titulo-id="tituloId">
        <div
            ref="raiz"
            class="relative isolate flex min-h-svh flex-col overflow-hidden"
            data-hero-fabricacion
            :data-modo-visual="modoVisual"
            @pointermove="alMoverPuntero"
        >
            <div
                ref="escenario"
                class="absolute inset-x-0 top-0 -z-10 h-[56svh] lg:top-(--altura-encabezado) lg:right-0 lg:bottom-0 lg:left-[46%] lg:h-auto"
                aria-hidden="true"
                data-sin-parallax
            >
                <canvas
                    v-if="modoVisual === '3d'"
                    ref="lienzo"
                    class="block size-full"
                    data-escena-3d
                />
                <FotoEditorial
                    v-else-if="modoVisual === 'respaldo' && datos.medioRespaldo"
                    :medio="datos.medioRespaldo"
                    relacion="auto"
                    class="size-full [&>div]:h-full"
                    sizes="(min-width: 1024px) 64vw, 100vw"
                    prioridad
                    :revelar="false"
                    :mostrar-credito="false"
                />
            </div>

            <div
                class="contenedor-tienda flex flex-1 flex-col justify-end pb-12 lg:pt-[calc(var(--altura-encabezado)+3rem)] lg:pb-20"
                :class="
                    modoVisual === 'ninguno'
                        ? 'pt-[calc(var(--altura-encabezado)+3rem)]'
                        : 'pt-[56svh]'
                "
            >
                <div
                    ref="contenido"
                    class="flex max-w-[46rem] flex-col gap-6 lg:max-w-[44%]"
                >
                    <p
                        v-if="datos.eslogan"
                        class="font-sans text-lg font-light tracking-wide text-sup-acento"
                    >
                        {{ datos.eslogan }}
                    </p>
                    <TituloRevelado
                        :id="tituloId"
                        etiqueta="h1"
                        :texto="datos.titular"
                        :escalon="70"
                        :animar="seccion.efectos.revelado"
                        class="titular text-hero font-bold"
                    />
                    <p
                        v-if="datos.subtitulo"
                        class="max-w-xl text-comercial whitespace-pre-line text-sup-texto-2"
                    >
                        {{ datos.subtitulo }}
                    </p>
                    <div
                        v-if="datos.ctaPrimario || datos.ctaSecundario"
                        class="flex flex-wrap gap-3 pt-2"
                    >
                        <BotonMagnetico
                            v-if="datos.ctaPrimario"
                            :href="datos.ctaPrimario.url"
                        >
                            {{ datos.ctaPrimario.texto }}
                        </BotonMagnetico>
                        <BotonMagnetico
                            v-if="datos.ctaSecundario"
                            :href="datos.ctaSecundario.url"
                            variante="secundario"
                        >
                            {{ datos.ctaSecundario.texto }}
                        </BotonMagnetico>
                    </div>
                </div>
            </div>
        </div>
    </EnvolturaSeccion>
</template>
