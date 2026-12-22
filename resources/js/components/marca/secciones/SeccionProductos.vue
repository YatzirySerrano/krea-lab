<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import EnlaceEditorial from '@/components/marca/EnlaceEditorial.vue';
import FotoEditorial from '@/components/marca/FotoEditorial.vue';
import { formatearPrecio } from '@/components/marca/formato';
import TituloRevelado from '@/components/marca/TituloRevelado.vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import type { SeccionProductos } from '@/types/contenido';

/**
 * Selección de productos. Variantes: `destacado` (por omisión: el primero ocupa
 * doble columna en escritorio) | `reticula` (todos iguales).
 */
const props = defineProps<{ seccion: SeccionProductos }>();

const tituloId = computed(() => `seccion-${props.seccion.id}-titulo`);
const revelar = computed(() => props.seccion.efectos.revelado);
const destacado = computed(
    () =>
        props.seccion.variante === 'carrusel' &&
        props.seccion.datos.productos.length > 2,
);
</script>

<template>
    <EnvolturaSeccion :seccion="seccion" :titulo-id="tituloId">
        <div class="contenedor-tienda py-20 lg:py-28">
            <header
                class="grid gap-6 border-b border-sup-borde pb-8 lg:grid-cols-12 lg:items-end"
            >
                <TituloRevelado
                    :id="tituloId"
                    :texto="seccion.datos.titulo"
                    :animar="revelar"
                    class="titular text-seccion lg:col-span-7"
                />
                <div class="flex flex-col gap-3 lg:col-span-4 lg:col-start-9">
                    <p
                        v-if="seccion.datos.texto"
                        class="text-comercial whitespace-pre-line text-sup-texto-2"
                    >
                        {{ seccion.datos.texto }}
                    </p>
                    <EnlaceEditorial
                        v-if="seccion.datos.enlace"
                        :enlace="seccion.datos.enlace"
                    />
                </div>
            </header>

            <ul
                class="mt-10 grid grid-cols-2 gap-x-4 gap-y-10 sm:gap-x-6 lg:grid-cols-12"
            >
                <li
                    v-for="(producto, indice) in seccion.datos.productos"
                    :key="producto.id"
                    v-reveal:up="
                        revelar ? { retraso: (indice % 4) * 80 } : false
                    "
                    :class="
                        destacado && indice === 0
                            ? 'col-span-2 lg:col-span-6 lg:row-span-2'
                            : 'lg:col-span-3'
                    "
                >
                    <Link
                        :href="producto.url"
                        class="group/producto flex h-full flex-col gap-3 rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-sup-acento focus-visible:ring-offset-4 focus-visible:ring-offset-sup-fondo"
                    >
                        <div class="overflow-hidden">
                            <div
                                class="transition-transform duration-[900ms] ease-marca group-hover/producto:scale-[1.03]"
                            >
                                <FotoEditorial
                                    v-if="producto.medio"
                                    :medio="producto.medio"
                                    :relacion="
                                        destacado && indice === 0
                                            ? '4/5'
                                            : '1/1'
                                    "
                                    :sizes="
                                        destacado && indice === 0
                                            ? '(min-width: 1024px) 50vw, 100vw'
                                            : '(min-width: 1024px) 25vw, 50vw'
                                    "
                                    :revelar="false"
                                    :mostrar-credito="false"
                                />
                                <div
                                    v-else
                                    class="aspect-square w-full bg-sup-texto/5"
                                    aria-hidden="true"
                                />
                            </div>
                        </div>
                        <div class="flex flex-col gap-1">
                            <h3
                                class="font-display font-semibold tracking-tight text-pretty"
                                :class="
                                    destacado && indice === 0
                                        ? 'text-subtitulo'
                                        : 'text-lg leading-snug'
                                "
                            >
                                {{ producto.nombre }}
                            </h3>
                            <p
                                class="flex flex-wrap items-baseline gap-x-2 text-sm"
                                data-numerico
                            >
                                <template
                                    v-if="
                                        producto.sujetoACotizacion ||
                                        producto.precioCentavos === null
                                    "
                                >
                                    <span class="text-sup-texto-2"
                                        >Sujeto a cotización</span
                                    >
                                </template>
                                <template v-else>
                                    <span class="font-medium">{{
                                        formatearPrecio(producto.precioCentavos)
                                    }}</span>
                                    <s
                                        v-if="producto.precioAnteriorCentavos"
                                        class="text-sup-texto-2"
                                        ><span class="sr-only">Antes </span
                                        >{{
                                            formatearPrecio(
                                                producto.precioAnteriorCentavos,
                                            )
                                        }}</s
                                    >
                                </template>
                            </p>
                            <p
                                v-if="producto.personalizable"
                                class="text-tecnico text-sup-acento"
                            >
                                Personalizable
                            </p>
                        </div>
                    </Link>
                </li>
            </ul>
        </div>
    </EnvolturaSeccion>
</template>
