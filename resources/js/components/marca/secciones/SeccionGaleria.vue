<script setup lang="ts">
import { computed } from 'vue';
import BarridoLaser from '@/components/marca/BarridoLaser.vue';
import FotoEditorial from '@/components/marca/FotoEditorial.vue';
import TituloRevelado from '@/components/marca/TituloRevelado.vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import type { SeccionGaleria } from '@/types/contenido';

/**
 * Galería fotográfica editorial (1 a 5 imágenes con pie opcional). Sin tarjetas: fotos
 * rectangulares grandes sobre la retícula de 12 columnas y pies discretos.
 *
 * - `mosaico` (por omisión): composición asimétrica que depende del número de imágenes;
 *   la principal ocupa 7 columnas y el resto se desfasa en altura y en columna.
 * - `franja`: una sola fila justificada en escritorio (cada foto crece en proporción a
 *   su relación de aspecto, todas a la misma altura); en móvil, carrusel nativo con
 *   desplazamiento horizontal y ajuste (sin desbordar la página).
 *
 * Parallax (`efectos.parallax`) en todas salvo en `franja`; barrido láser opcional solo en la principal.
 */
const props = defineProps<{ seccion: SeccionGaleria }>();

const tituloId = computed(() =>
    props.seccion.datos.titulo ? `seccion-${props.seccion.id}-titulo` : null,
);
const revelar = computed(() => props.seccion.efectos.revelado);
const franja = computed(() => props.seccion.variante === 'franja');
const imagenes = computed(() => props.seccion.datos.imagenes.slice(0, 5));
const hayEncabezado = computed(() =>
    Boolean(props.seccion.datos.titulo || props.seccion.datos.texto),
);

type Colocacion = { clase: string; relacion: string; sizes: string };

/**
 * Colocación de cada imagen del mosaico según cuántas hay. Móvil: retícula de 2
 * columnas (principal y cuarta a todo el ancho); escritorio: 12 columnas.
 */
function colocacion(indice: number, total: number): Colocacion {
    const ancha = '(min-width: 1024px) 58vw, 100vw';
    const media = '(min-width: 1024px) 42vw, 50vw';
    const chica = '(min-width: 1024px) 30vw, 50vw';

    if (total === 1) {
        return {
            clase: 'col-span-2 lg:col-span-10 lg:col-start-2',
            relacion: '16/9',
            sizes: '(min-width: 1024px) 84vw, 100vw',
        };
    }

    if (total === 2) {
        return indice === 0
            ? {
                  clase: 'col-span-2 lg:col-span-7',
                  relacion: '4/5',
                  sizes: ancha,
              }
            : {
                  clase: 'col-span-2 sm:col-span-1 sm:col-start-2 lg:col-span-4 lg:col-start-9 lg:mt-48',
                  relacion: '3/4',
                  sizes: chica,
              };
    }

    const patron: Colocacion[] = [
        {
            clase: 'col-span-2 lg:col-span-7 lg:row-span-2',
            relacion: '4/5',
            sizes: ancha,
        },
        {
            clase: 'lg:col-span-5 lg:col-start-8',
            relacion: '4/3',
            sizes: media,
        },
        {
            clase: 'lg:col-span-4 lg:col-start-9 lg:self-start',
            relacion: '1/1',
            sizes: chica,
        },
        {
            clase: 'col-span-2 lg:col-span-6 lg:col-start-2 lg:mt-10',
            relacion: '3/2',
            sizes: ancha,
        },
        {
            clase: 'col-span-2 sm:col-span-1 sm:col-start-2 lg:col-span-3 lg:col-start-9 lg:mt-40',
            relacion: '4/5',
            sizes: chica,
        },
    ];

    return patron[indice] ?? patron[1]!;
}

/** Relación de aspecto real del medio (para la fila justificada de `franja`). */
function proporcion(ancho: number | null, alto: number | null): number {
    return ancho && alto ? Math.min(2.2, Math.max(0.55, ancho / alto)) : 1;
}
</script>

<template>
    <EnvolturaSeccion :seccion="seccion" :titulo-id="tituloId">
        <div class="contenedor-tienda py-20 lg:py-32" data-galeria>
            <header
                v-if="hayEncabezado"
                class="mb-12 grid gap-6 lg:mb-20 lg:grid-cols-12 lg:items-end lg:gap-6"
            >
                <TituloRevelado
                    v-if="seccion.datos.titulo"
                    :id="tituloId ?? undefined"
                    :texto="seccion.datos.titulo"
                    :animar="revelar"
                    class="titular text-seccion lg:col-span-7"
                />
                <p
                    v-if="seccion.datos.texto"
                    v-reveal:up="revelar ? { retraso: 120 } : false"
                    class="max-w-md text-comercial whitespace-pre-line text-sup-texto-2 lg:col-span-4 lg:col-start-9"
                >
                    {{ seccion.datos.texto }}
                </p>
            </header>

            <!-- Franja: fila justificada en escritorio, carrusel nativo en móvil y tableta. -->
            <ul
                v-if="franja"
                class="-mx-4 flex snap-x snap-mandatory gap-3 overflow-x-auto overscroll-x-contain px-4 pb-2 sm:-mx-6 sm:px-6 lg:mx-0 lg:gap-4 lg:overflow-visible lg:px-0 lg:pb-0"
                data-galeria-franja
            >
                <li
                    v-for="(imagen, indice) in imagenes"
                    :key="indice"
                    class="w-[78vw] shrink-0 snap-start sm:w-[46vw] lg:w-auto lg:min-w-0 lg:shrink"
                    :style="{
                        flexGrow: proporcion(
                            imagen.medio.ancho,
                            imagen.medio.alto,
                        ),
                        flexBasis: 0,
                    }"
                    data-galeria-imagen
                >
                    <figure class="flex flex-col gap-3">
                        <div class="lg:h-[min(64svh,34rem)]">
                            <BarridoLaser
                                :activo="
                                    seccion.datos.barridoLaser && indice === 0
                                "
                                class="h-full"
                            >
                                <FotoEditorial
                                    :medio="imagen.medio"
                                    relacion="4/5"
                                    class="lg:h-full lg:[&>div]:aspect-auto! lg:[&>div]:h-full"
                                    sizes="(min-width: 1024px) 34vw, 78vw"
                                    :revelar="revelar"
                                    :mostrar-credito="false"
                                />
                            </BarridoLaser>
                        </div>
                        <figcaption
                            v-if="imagen.pie || imagen.medio.credito"
                            class="flex flex-col gap-0.5 text-tecnico text-sup-texto-2"
                        >
                            <span v-if="imagen.pie">{{ imagen.pie }}</span>
                            <span v-if="imagen.medio.credito">{{
                                imagen.medio.credito
                            }}</span>
                        </figcaption>
                    </figure>
                </li>
            </ul>

            <!-- Mosaico asimétrico. -->
            <ul
                v-else
                class="grid grid-cols-2 gap-x-3 gap-y-10 sm:gap-x-6 lg:grid-cols-12 lg:gap-x-6 lg:gap-y-16"
                data-galeria-mosaico
            >
                <li
                    v-for="(imagen, indice) in imagenes"
                    :key="indice"
                    :class="colocacion(indice, imagenes.length).clase"
                    data-galeria-imagen
                >
                    <figure class="flex flex-col gap-3">
                        <BarridoLaser
                            :activo="seccion.datos.barridoLaser && indice === 0"
                        >
                            <FotoEditorial
                                :medio="imagen.medio"
                                :relacion="
                                    colocacion(indice, imagenes.length).relacion
                                "
                                :sizes="
                                    colocacion(indice, imagenes.length).sizes
                                "
                                :parallax="seccion.efectos.parallax"
                                :revelar="revelar"
                                :prioridad="false"
                                :mostrar-credito="false"
                            />
                        </BarridoLaser>
                        <figcaption
                            v-if="imagen.pie || imagen.medio.credito"
                            class="flex max-w-sm flex-col gap-0.5 border-l border-sup-borde pl-3 text-tecnico text-sup-texto-2"
                        >
                            <span v-if="imagen.pie">{{ imagen.pie }}</span>
                            <span v-if="imagen.medio.credito">{{
                                imagen.medio.credito
                            }}</span>
                        </figcaption>
                    </figure>
                </li>
            </ul>
        </div>
    </EnvolturaSeccion>
</template>
