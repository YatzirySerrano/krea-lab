<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import FotoEditorial from '@/components/marca/FotoEditorial.vue';
import TituloRevelado from '@/components/marca/TituloRevelado.vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import type { SeccionColecciones } from '@/types/contenido';

/** Colecciones en ritmo asimétrico (ancha / estrecha alternadas). */
const props = defineProps<{ seccion: SeccionColecciones }>();

const tituloId = computed(() => `seccion-${props.seccion.id}-titulo`);
const revelar = computed(() => props.seccion.efectos.revelado);

/** Patrón de columnas en escritorio: 7 + 5, 5 + 7… */
function columnas(indice: number): string {
    const fila = Math.floor(indice / 2);
    const primero = indice % 2 === 0;
    const ancha = fila % 2 === 0 ? primero : !primero;

    return ancha ? 'lg:col-span-7' : 'lg:col-span-5 lg:mt-24';
}
</script>

<template>
    <EnvolturaSeccion :seccion="seccion" :titulo-id="tituloId">
        <div class="contenedor-tienda py-20 lg:py-28">
            <TituloRevelado
                :id="tituloId"
                :texto="seccion.datos.titulo"
                :animar="revelar"
                class="max-w-4xl titular text-seccion"
            />

            <ul class="mt-12 grid gap-x-6 gap-y-14 lg:grid-cols-12">
                <li
                    v-for="(coleccion, indice) in seccion.datos.colecciones"
                    :key="coleccion.id"
                    :class="columnas(indice)"
                >
                    <Link
                        :href="coleccion.url"
                        class="group/coleccion flex flex-col gap-4 rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-sup-acento focus-visible:ring-offset-4 focus-visible:ring-offset-sup-fondo"
                    >
                        <FotoEditorial
                            v-if="coleccion.medio"
                            :medio="coleccion.medio"
                            :relacion="
                                columnas(indice).includes('7') ? '4/3' : '4/5'
                            "
                            sizes="(min-width: 1024px) 55vw, 100vw"
                            :parallax="seccion.efectos.parallax"
                            :revelar="revelar"
                            :mostrar-credito="false"
                        />
                        <div
                            class="flex flex-col gap-1 border-t border-sup-borde pt-4"
                        >
                            <h3
                                class="font-display text-subtitulo font-semibold transition-colors duration-(--duracion-micro) group-hover/coleccion:text-sup-acento"
                            >
                                {{ coleccion.nombre }}
                            </h3>
                            <p
                                v-if="coleccion.descripcion"
                                class="max-w-prose text-comercial text-sup-texto-2"
                            >
                                {{ coleccion.descripcion }}
                            </p>
                        </div>
                    </Link>
                </li>
            </ul>
        </div>
    </EnvolturaSeccion>
</template>
