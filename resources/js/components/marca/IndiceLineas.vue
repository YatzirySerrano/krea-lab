<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import FotoEditorial from '@/components/marca/FotoEditorial.vue';
import TituloRevelado from '@/components/marca/TituloRevelado.vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import type { SeccionIndiceLineas } from '@/types/contenido';

/**
 * Índice de líneas de negocio.
 *
 * Escritorio: títulos grandes con separadores de 1 px a la izquierda; a la
 * derecha, foto fija (sticky) y descripción de la línea activa. El activo cambia
 * con el desplazamiento, el puntero o el foco del teclado.
 * Móvil: lista vertical con foto por elemento (sin hover).
 */
const props = defineProps<{ seccion: SeccionIndiceLineas }>();

const activo = ref(0);
const lista = ref<HTMLElement | null>(null);
const tituloId = computed(() =>
    props.seccion.datos.titulo ? `seccion-${props.seccion.id}-titulo` : null,
);
const lineaActiva = computed(
    () => props.seccion.datos.lineas[activo.value] ?? null,
);
const revelar = computed(() => props.seccion.efectos.revelado);

/**
 * Foto mostrada: la de la línea activa; si esa línea no tiene medio, se conserva la
 * última que sí tenía (la columna nunca queda vacía mientras exista alguna foto).
 */
const fotoVisible = ref(0);
const hayFotos = computed(() =>
    props.seccion.datos.lineas.some((linea) => linea.medio !== null),
);

watch(
    activo,
    (indice) => {
        const lineas = props.seccion.datos.lineas;

        if (lineas[indice]?.medio) {
            fotoVisible.value = indice;
        } else if (!lineas[fotoVisible.value]?.medio) {
            fotoVisible.value = Math.max(
                0,
                lineas.findIndex((linea) => linea.medio !== null),
            );
        }
    },
    { immediate: true },
);

let observador: IntersectionObserver | null = null;

onMounted(() => {
    if (!lista.value || !('IntersectionObserver' in window)) {
        return;
    }

    // Activa el elemento que cruza la banda central del viewport.
    observador = new IntersectionObserver(
        (entradas) => {
            for (const entrada of entradas) {
                if (entrada.isIntersecting) {
                    activo.value = Number(
                        (entrada.target as HTMLElement).dataset.indice ?? 0,
                    );
                }
            }
        },
        { rootMargin: '-45% 0px -45% 0px' },
    );

    lista.value
        .querySelectorAll<HTMLElement>('[data-indice]')
        .forEach((elemento) => observador?.observe(elemento));
});

onBeforeUnmount(() => observador?.disconnect());

const claseTitulo =
    'font-display text-[clamp(2rem,1.2rem+3vw,4.25rem)] leading-[1.02] font-semibold tracking-[-0.03em] transition-colors duration-(--duracion-lenta) ease-marca';
</script>

<template>
    <EnvolturaSeccion :seccion="seccion" :titulo-id="tituloId">
        <div class="contenedor-tienda py-20 lg:py-28">
            <TituloRevelado
                v-if="seccion.datos.titulo"
                :id="tituloId ?? undefined"
                :texto="seccion.datos.titulo"
                :animar="revelar"
                class="mb-10 max-w-3xl font-display text-subtitulo font-semibold lg:mb-16"
            />

            <!-- Escritorio -->
            <div class="hidden lg:grid lg:grid-cols-12 lg:gap-6">
                <ol ref="lista" class="col-span-7 border-t border-sup-borde">
                    <li
                        v-for="(linea, indice) in seccion.datos.lineas"
                        :key="linea.id"
                        :data-indice="indice"
                        class="border-b border-sup-borde"
                    >
                        <component
                            :is="linea.url ? Link : 'button'"
                            v-bind="
                                linea.url
                                    ? { href: linea.url }
                                    : { type: 'button' }
                            "
                            class="group/linea flex w-full items-baseline gap-6 py-6 text-left outline-none focus-visible:ring-2 focus-visible:ring-sup-acento focus-visible:ring-offset-4 focus-visible:ring-offset-sup-fondo"
                            :aria-describedby="`linea-${seccion.id}-${linea.id}-resumen`"
                            @mouseenter="activo = indice"
                            @focus="activo = indice"
                        >
                            <span
                                :class="[
                                    claseTitulo,
                                    activo === indice
                                        ? 'text-sup-texto'
                                        : 'text-sup-texto/45 group-hover/linea:text-sup-texto/75',
                                ]"
                                >{{ linea.titulo }}</span
                            >
                            <span
                                v-if="!linea.disponible"
                                class="font-mono text-tecnico tracking-wide text-sup-texto-2 uppercase"
                                >Próximamente</span
                            >
                            <span
                                :id="`linea-${seccion.id}-${linea.id}-resumen`"
                                class="sr-only"
                                >{{ linea.resumen }}</span
                            >
                        </component>
                    </li>
                </ol>

                <div class="col-span-4 col-start-9">
                    <div
                        class="sticky top-[calc(var(--altura-encabezado)+2rem)] flex flex-col gap-5"
                        aria-hidden="true"
                    >
                        <div
                            v-if="hayFotos"
                            class="relative aspect-[4/5] overflow-hidden"
                        >
                            <div
                                v-for="(linea, indice) in seccion.datos.lineas"
                                :key="linea.id"
                                class="absolute inset-0 transition-[opacity,scale] duration-700 ease-marca"
                                :class="
                                    fotoVisible === indice
                                        ? 'scale-100 opacity-100'
                                        : 'scale-[1.04] opacity-0'
                                "
                            >
                                <FotoEditorial
                                    v-if="linea.medio"
                                    :medio="linea.medio"
                                    relacion="4/5"
                                    sizes="33vw"
                                    :revelar="false"
                                    :mostrar-credito="false"
                                />
                            </div>
                        </div>
                        <p
                            v-if="lineaActiva"
                            class="min-h-[4.8em] max-w-prose text-comercial text-sup-texto-2"
                        >
                            {{ lineaActiva.resumen }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Móvil y tableta -->
            <ol class="flex flex-col gap-14 lg:hidden">
                <li
                    v-for="linea in seccion.datos.lineas"
                    :key="linea.id"
                    v-reveal:up="revelar ? undefined : false"
                    class="flex flex-col gap-4"
                >
                    <FotoEditorial
                        v-if="linea.medio"
                        :medio="linea.medio"
                        relacion="4/3"
                        sizes="100vw"
                        :revelar="false"
                        :mostrar-credito="false"
                    />
                    <div
                        class="flex flex-col gap-2 border-t border-sup-borde pt-4"
                    >
                        <h3 class="font-display text-subtitulo font-semibold">
                            <Link
                                v-if="linea.url"
                                :href="linea.url"
                                class="outline-none focus-visible:text-sup-acento focus-visible:underline"
                                >{{ linea.titulo }}</Link
                            >
                            <template v-else>{{ linea.titulo }}</template>
                        </h3>
                        <p
                            v-if="!linea.disponible"
                            class="font-mono text-tecnico tracking-wide text-sup-texto-2 uppercase"
                        >
                            Próximamente
                        </p>
                        <p class="text-comercial text-sup-texto-2">
                            {{ linea.resumen }}
                        </p>
                    </div>
                </li>
            </ol>
        </div>
    </EnvolturaSeccion>
</template>
