<script setup lang="ts">
import { computed, ref } from 'vue';
import BotonMagnetico from '@/components/marca/BotonMagnetico.vue';
import FotoEditorial from '@/components/marca/FotoEditorial.vue';
import TituloRevelado from '@/components/marca/TituloRevelado.vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import { useGsap } from '@/composables/useGsap';
import type { SeccionPersonalizacion } from '@/types/contenido';

/**
 * Personalización: cómo se pide una pieza a medida. Pasos tipográficos grandes
 * unidos por una línea de progreso vertical que se rellena con el desplazamiento
 * (scrub) y marca cada paso alcanzado. Hasta dos CTA (magnéticos en escritorio).
 *
 * - `pasos` (por omisión): titular, texto, CTA y foto fijos (sticky) a la izquierda;
 *   pasos a la derecha.
 * - `dividida`: la foto ocupa la mitad izquierda a sangre (fija en escritorio) y el
 *   titular con los pasos y las CTA van a la derecha.
 *
 * Sin JavaScript o con movimiento reducido la línea aparece completa y todos los pasos
 * marcados. Los pasos son una secuencia real: se marcan con `<ol>`.
 */
const props = defineProps<{ seccion: SeccionPersonalizacion }>();

const raiz = ref<HTMLElement | null>(null);
const tituloId = computed(() => `seccion-${props.seccion.id}-titulo`);
const revelar = computed(() => props.seccion.efectos.revelado);
const dividida = computed(() => props.seccion.variante === 'dividida');
const datos = computed(() => props.seccion.datos);
const hayCta = computed(() =>
    Boolean(datos.value.ctaPrimario || datos.value.ctaSecundario),
);

useGsap(raiz, ({ gsap, raiz: elemento }) => {
    const lista = elemento.querySelector<HTMLElement>('[data-pasos]');
    const relleno = elemento.querySelector<HTMLElement>('[data-progreso]');

    if (!lista || !relleno) {
        return;
    }

    gsap.fromTo(
        relleno,
        { scaleY: 0 },
        {
            scaleY: 1,
            ease: 'none',
            scrollTrigger: {
                trigger: lista,
                start: 'top 70%',
                end: 'bottom 55%',
                scrub: 0.5,
            },
        },
    );

    lista.querySelectorAll<HTMLElement>('[data-paso]').forEach((paso) => {
        gsap.fromTo(
            paso,
            { '--paso-alcanzado': 0 },
            {
                '--paso-alcanzado': 1,
                ease: 'none',
                scrollTrigger: {
                    trigger: paso,
                    start: 'top 62%',
                    end: 'top 52%',
                    scrub: 0.4,
                },
            },
        );
    });
});
</script>

<template>
    <EnvolturaSeccion :seccion="seccion" :titulo-id="tituloId">
        <div
            ref="raiz"
            class="relative"
            :class="dividida ? 'lg:grid lg:grid-cols-2' : ''"
            data-personalizacion
        >
            <!-- Foto a sangre (dividida). -->
            <div
                v-if="dividida && datos.medio"
                class="lg:relative lg:min-h-full"
            >
                <div
                    class="aspect-[4/3] lg:sticky lg:top-0 lg:aspect-auto lg:h-svh"
                >
                    <FotoEditorial
                        :medio="datos.medio"
                        relacion="auto"
                        class="size-full [&>div]:h-full"
                        sizes="(min-width: 1024px) 50vw, 100vw"
                        :parallax="seccion.efectos.parallax"
                        :revelar="revelar"
                        :mostrar-credito="false"
                    />
                </div>
            </div>

            <div
                class="contenedor-tienda grid gap-14 py-20 lg:gap-6 lg:py-32"
                :class="
                    dividida
                        ? 'lg:mx-0 lg:max-w-none lg:grid-cols-6 lg:px-16 xl:px-24'
                        : 'lg:grid-cols-12'
                "
            >
                <div
                    class="flex flex-col gap-8"
                    :class="
                        dividida
                            ? 'lg:col-span-6'
                            : 'lg:sticky lg:top-[calc(var(--altura-encabezado)+2rem)] lg:col-span-5 lg:self-start'
                    "
                >
                    <TituloRevelado
                        :id="tituloId"
                        :texto="datos.titulo"
                        :animar="revelar"
                        class="titular text-seccion"
                    />
                    <p
                        v-if="datos.texto"
                        v-reveal:up="revelar ? { retraso: 120 } : false"
                        class="max-w-md text-comercial whitespace-pre-line text-sup-texto-2"
                    >
                        {{ datos.texto }}
                    </p>
                    <div
                        v-if="hayCta && !dividida"
                        class="hidden flex-wrap gap-3 lg:flex"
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
                    <FotoEditorial
                        v-if="!dividida && datos.medio"
                        :medio="datos.medio"
                        relacion="4/3"
                        class="mt-2 max-lg:hidden"
                        sizes="(min-width: 1024px) 36vw, 100vw"
                        :parallax="seccion.efectos.parallax"
                        :revelar="revelar"
                        :mostrar-credito="false"
                    />
                </div>

                <div
                    class="flex flex-col gap-12"
                    :class="
                        dividida
                            ? 'lg:col-span-6'
                            : 'lg:col-span-6 lg:col-start-7'
                    "
                >
                    <ol
                        v-if="datos.pasos.length"
                        class="relative flex flex-col"
                        data-pasos
                    >
                        <!-- Línea de progreso: pista de 1 px y relleno de acento. -->
                        <span
                            class="absolute top-3 bottom-3 left-[7px] w-px bg-sup-borde"
                            aria-hidden="true"
                        >
                            <span
                                class="absolute inset-0 origin-top bg-sup-acento will-change-transform"
                                data-progreso
                            />
                        </span>
                        <li
                            v-for="(paso, indice) in datos.pasos"
                            :key="indice"
                            class="paso relative grid grid-cols-[15px_1fr] gap-x-6 pb-12 last:pb-0 sm:gap-x-8 lg:pb-16"
                            data-paso
                        >
                            <span
                                class="paso__marca relative mt-[0.55em] size-[15px] rounded-full border border-sup-acento bg-sup-fondo"
                                aria-hidden="true"
                            />
                            <div
                                class="flex flex-col gap-3 border-b border-sup-borde pb-10 lg:pb-14"
                                :class="
                                    indice === datos.pasos.length - 1
                                        ? 'border-b-0 pb-0 lg:pb-0'
                                        : ''
                                "
                            >
                                <h3
                                    class="paso__titulo font-display text-[clamp(1.75rem,1.2rem+2.2vw,3.25rem)] leading-[1.04] font-semibold tracking-[-0.03em] text-balance"
                                >
                                    {{ paso.titulo }}
                                </h3>
                                <p
                                    class="max-w-lg text-comercial whitespace-pre-line text-sup-texto-2"
                                >
                                    {{ paso.texto }}
                                </p>
                            </div>
                        </li>
                    </ol>

                    <FotoEditorial
                        v-if="!dividida && datos.medio"
                        :medio="datos.medio"
                        relacion="4/3"
                        class="lg:hidden"
                        sizes="100vw"
                        :revelar="revelar"
                        :mostrar-credito="false"
                    />

                    <div
                        v-if="hayCta"
                        class="flex flex-wrap gap-3"
                        :class="dividida ? '' : 'lg:hidden'"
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

<style scoped>
/*
 * `--paso-alcanzado` (0 → 1) lo anima GSAP al cruzar cada paso. Sin JS o con movimiento
 * reducido vale 1: todos los pasos aparecen marcados y a plena opacidad.
 */
@property --paso-alcanzado {
    syntax: '<number>';
    inherits: true;
    initial-value: 1;
}

.paso__marca::after {
    content: '';
    position: absolute;
    inset: 3px;
    border-radius: 9999px;
    background-color: var(--sup-acento);
    scale: var(--paso-alcanzado);
}

.paso__titulo {
    opacity: calc(0.45 + 0.55 * var(--paso-alcanzado));
}
</style>
