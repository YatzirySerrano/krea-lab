<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import { buscar, catalogo } from '@/routes/tienda';
import { index as coleccionesIndex } from '@/routes/tienda/colecciones';
import type { DatosTienda } from '@/types/tienda';

/**
 * Anuncios vigentes y navegación funcional del catálogo (catálogo, colecciones y buscador).
 * Pensada para integrarse después en `StoreLayout` (propiedad del agente de identidad visual).
 */
const props = withDefaults(defineProps<{ busquedaInicial?: string | null }>(), {
    busquedaInicial: null,
});

const page = usePage();
const tienda = computed(() => page.props.tienda as DatosTienda | undefined);
const texto = ref(props.busquedaInicial ?? '');

function enviarBusqueda(): void {
    const q = texto.value.trim();

    if (q === '') {
        return;
    }

    router.get(buscar.url({ query: { q } }));
}
</script>

<template>
    <div class="border-b bg-background">
        <ul
            v-if="tienda?.anuncios.length"
            class="border-b bg-muted/60 text-center text-xs text-foreground"
            aria-label="Anuncios"
        >
            <li
                v-for="anuncio in tienda.anuncios"
                :key="anuncio.id"
                class="px-4 py-2"
            >
                {{ anuncio.texto }}
                <a
                    v-if="anuncio.enlace"
                    :href="anuncio.enlace.url"
                    class="ml-1 font-medium underline underline-offset-4"
                    >{{ anuncio.enlace.texto }}</a
                >
            </li>
        </ul>
        <div
            class="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-2 sm:px-6"
        >
            <nav aria-label="Tienda" class="flex items-center gap-5 text-sm">
                <Link
                    :href="catalogo()"
                    class="text-muted-foreground hover:text-foreground"
                    >Catálogo</Link
                >
                <Link
                    :href="coleccionesIndex()"
                    class="text-muted-foreground hover:text-foreground"
                    >Colecciones</Link
                >
            </nav>
            <form
                role="search"
                class="flex w-full max-w-xs items-center gap-2 rounded-md border px-2 sm:w-auto"
                @submit.prevent="enviarBusqueda"
            >
                <Search
                    class="size-4 text-muted-foreground"
                    aria-hidden="true"
                />
                <label for="busqueda-tienda" class="sr-only"
                    >Buscar productos</label
                >
                <input
                    id="busqueda-tienda"
                    v-model="texto"
                    type="search"
                    maxlength="100"
                    placeholder="Buscar productos"
                    class="h-8 w-full bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                />
            </form>
        </div>
    </div>
</template>
