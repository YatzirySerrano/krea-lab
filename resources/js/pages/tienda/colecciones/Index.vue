<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import EstadoVacioTienda from '@/components/tienda/EstadoVacioTienda.vue';
import ImagenMedio from '@/components/tienda/ImagenMedio.vue';
import MetaSeo from '@/components/tienda/MetaSeo';
import Migas from '@/components/tienda/Migas.vue';
import { catalogo } from '@/routes/tienda';
import type { PropsColecciones } from '@/types/tienda';

defineProps<PropsColecciones>();
</script>

<template>
    <div class="flex flex-1 flex-col">
        <MetaSeo :seo="seo" />

        <div
            class="contenedor-tienda flex w-full flex-col gap-10 pt-8 pb-20 lg:pt-12"
        >
            <header class="flex flex-col gap-5 border-b border-sup-borde pb-8">
                <Migas :migas="migas" />
                <h1 class="titular text-seccion">Colecciones</h1>
            </header>

            <ul
                v-if="colecciones.length"
                class="grid gap-x-6 gap-y-12 sm:grid-cols-2 lg:grid-cols-3"
            >
                <li
                    v-for="(coleccion, indice) in colecciones"
                    :key="coleccion.id"
                >
                    <Link
                        :href="coleccion.url"
                        prefetch
                        class="group flex flex-col gap-3 rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-4"
                    >
                        <div
                            class="aspect-[4/3] overflow-hidden rounded-md bg-muted"
                        >
                            <ImagenMedio
                                v-if="coleccion.medio"
                                :medio="coleccion.medio"
                                :prioridad="indice === 0"
                                :mostrar-credito="false"
                                sizes="(min-width: 1360px) 440px, (min-width: 1024px) 32vw, (min-width: 640px) 50vw, 100vw"
                                clase="h-full w-full transition-[scale] duration-(--duracion-base) group-hover:scale-[1.02]"
                            />
                        </div>
                        <span
                            class="font-display text-xl font-semibold group-hover:underline"
                            >{{ coleccion.nombre }}</span
                        >
                        <span
                            v-if="coleccion.descripcion"
                            class="line-clamp-2 text-sm text-muted-foreground"
                            >{{ coleccion.descripcion }}</span
                        >
                    </Link>
                </li>
            </ul>
            <EstadoVacioTienda
                v-else
                titulo="Sin colecciones publicadas"
                descripcion="Todavía no hay colecciones disponibles."
            >
                <Link
                    :href="catalogo()"
                    prefetch
                    class="inline-flex h-11 items-center rounded-md border border-input px-4 text-sm outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                    >Ver catálogo</Link
                >
            </EstadoVacioTienda>
        </div>
    </div>
</template>
