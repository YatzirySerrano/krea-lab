<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import type { DatosTienda } from '@/types/tienda';

/**
 * Franja de anuncios vigentes (prop compartida `tienda.anuncios`, administrada en el ERP).
 *
 * Vive dentro del encabezado fijo de `StoreLayout` y siempre es sólida, también sobre un hero
 * transparente. Altura fija (`h-11`, la misma que reserva el layout) para no provocar CLS.
 * Sin rotación automática (WCAG 2.2.2): con varios anuncios se cambia con «anterior / siguiente».
 */
const props = defineProps<{ anuncios: DatosTienda['anuncios'] }>();

const indice = ref(0);
const actual = computed(
    () => props.anuncios[indice.value] ?? props.anuncios[0] ?? null,
);
const varios = computed(() => props.anuncios.length > 1);

watch(
    () => props.anuncios.length,
    () => {
        indice.value = 0;
    },
);

function mover(paso: number): void {
    const total = props.anuncios.length;

    indice.value = (indice.value + paso + total) % total;
}

function esInterno(url: string): boolean {
    return url.startsWith('/') && !url.startsWith('//');
}

const claseFlecha =
    'inline-flex size-11 shrink-0 items-center justify-center text-crema-tenue outline-none hover:text-crema focus-visible:ring-2 focus-visible:ring-agua focus-visible:ring-inset';
</script>

<template>
    <section
        v-if="actual"
        aria-label="Anuncios"
        aria-roledescription="carrusel"
        class="h-11 border-b border-crema/10 bg-marino-profundo text-crema-tenue"
        data-barra-anuncios
    >
        <div class="contenedor-tienda flex h-full items-center gap-1">
            <button
                v-if="varios"
                type="button"
                :class="claseFlecha"
                aria-label="Anuncio anterior"
                @click="mover(-1)"
            >
                <ChevronLeft class="size-4" aria-hidden="true" />
            </button>
            <p
                class="line-clamp-2 min-w-0 flex-1 text-center text-xs leading-4"
                aria-live="polite"
            >
                <span v-if="varios" class="sr-only"
                    >Anuncio {{ indice + 1 }} de {{ anuncios.length }}:
                </span>
                <span>{{ actual.texto }}</span>
                <template v-if="actual.enlace">
                    {{ ' ' }}
                    <Link
                        v-if="esInterno(actual.enlace.url)"
                        :href="actual.enlace.url"
                        class="font-medium text-crema underline underline-offset-4 outline-none hover:text-agua focus-visible:ring-2 focus-visible:ring-agua"
                        >{{ actual.enlace.texto }}</Link
                    >
                    <a
                        v-else
                        :href="actual.enlace.url"
                        class="font-medium text-crema underline underline-offset-4 outline-none hover:text-agua focus-visible:ring-2 focus-visible:ring-agua"
                        rel="noopener"
                        >{{ actual.enlace.texto }}</a
                    >
                </template>
            </p>
            <button
                v-if="varios"
                type="button"
                :class="claseFlecha"
                aria-label="Anuncio siguiente"
                @click="mover(1)"
            >
                <ChevronRight class="size-4" aria-hidden="true" />
            </button>
        </div>
    </section>
</template>
