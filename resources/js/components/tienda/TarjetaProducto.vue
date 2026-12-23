<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ImagenMedio from '@/components/tienda/ImagenMedio.vue';
import Precio from '@/components/tienda/Precio.vue';
import { etiquetasDisponibilidad } from '@/lib/tienda';
import type { ProductoResumen } from '@/types/contenido';
import type { ProductoTarjeta } from '@/types/tienda';

/**
 * Tarjeta de producto del catálogo y de las secciones del CMS.
 *
 * Un solo destino para el teclado y los lectores de pantalla (el nombre); la imagen también enlaza
 * con el puntero pero queda fuera del orden de foco. Prefetch de Inertia al pasar el puntero.
 * `prioridad` solo para las primeras tarjetas visibles al cargar.
 */
withDefaults(
    defineProps<{
        producto: ProductoResumen | ProductoTarjeta;
        prioridad?: boolean;
        sizes?: string;
    }>(),
    {
        prioridad: false,
        sizes: '(min-width: 1360px) 340px, (min-width: 1024px) 24vw, (min-width: 640px) 33vw, 50vw',
    },
);
</script>

<template>
    <article class="group relative flex flex-col gap-3">
        <Link
            :href="producto.url"
            prefetch
            class="block overflow-hidden rounded-md bg-muted"
            tabindex="-1"
            aria-hidden="true"
        >
            <div class="aspect-square w-full">
                <ImagenMedio
                    v-if="producto.medio"
                    :medio="producto.medio"
                    :sizes="sizes"
                    :prioridad="prioridad"
                    :mostrar-credito="false"
                    clase="h-full w-full transition-[scale] duration-(--duracion-base) group-hover:scale-[1.02]"
                />
            </div>
        </Link>
        <div class="flex flex-col gap-1">
            <p
                v-if="'categoria' in producto && producto.categoria"
                class="text-xs text-muted-foreground"
            >
                {{ producto.categoria }}
            </p>
            <h3 class="text-sm font-medium text-foreground">
                <Link
                    :href="producto.url"
                    prefetch
                    class="inline-flex min-h-11 items-center rounded-sm outline-none hover:underline focus-visible:underline focus-visible:ring-2 focus-visible:ring-ring sm:min-h-0"
                    >{{ producto.nombre }}</Link
                >
            </h3>
            <Precio
                :precio-centavos="producto.precioCentavos"
                :precio-anterior-centavos="producto.precioAnteriorCentavos"
                :desde="'precioDesde' in producto && producto.precioDesde"
            />
            <p class="flex flex-wrap gap-x-3 text-xs text-muted-foreground">
                <span v-if="producto.personalizable">Personalizable</span>
                <span v-if="'disponibilidad' in producto">{{
                    etiquetasDisponibilidad[producto.disponibilidad]
                }}</span>
            </p>
        </div>
    </article>
</template>
