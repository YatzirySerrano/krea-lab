<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import BarraTienda from '@/components/tienda/BarraTienda.vue';
import ImagenMedio from '@/components/tienda/ImagenMedio.vue';
import MetaSeo from '@/components/tienda/MetaSeo';
import Migas from '@/components/tienda/Migas.vue';
import type { PropsColecciones } from '@/types/tienda';

defineProps<PropsColecciones>();
</script>

<template>
    <div class="flex flex-1 flex-col">
        <MetaSeo :seo="seo" />
        <BarraTienda />

        <div
            class="mx-auto flex w-full max-w-6xl flex-col gap-8 px-4 py-10 sm:px-6"
        >
            <header class="flex flex-col gap-4">
                <Migas :migas="migas" />
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    Colecciones
                </h1>
            </header>

            <ul
                v-if="colecciones.length"
                class="grid gap-8 sm:grid-cols-2 lg:grid-cols-3"
            >
                <li v-for="coleccion in colecciones" :key="coleccion.id">
                    <Link
                        :href="coleccion.url"
                        class="group flex flex-col gap-3"
                    >
                        <div
                            class="aspect-[4/3] overflow-hidden rounded-md bg-muted"
                        >
                            <ImagenMedio
                                v-if="coleccion.medio"
                                :medio="coleccion.medio"
                                clase="h-full w-full"
                            />
                        </div>
                        <span
                            class="text-lg font-medium group-hover:underline"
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
            <p v-else class="border-y py-16 text-muted-foreground">
                Sin colecciones disponibles.
            </p>
        </div>
    </div>
</template>
