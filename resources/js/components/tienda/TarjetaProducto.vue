<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ImagenMedio from '@/components/tienda/ImagenMedio.vue';
import Precio from '@/components/tienda/Precio.vue';
import { etiquetasDisponibilidad } from '@/lib/tienda';
import type { ProductoResumen } from '@/types/contenido';
import type { ProductoTarjeta } from '@/types/tienda';

defineProps<{
    producto: ProductoResumen | ProductoTarjeta;
}>();
</script>

<template>
    <article class="group flex flex-col gap-3">
        <Link
            :href="producto.url"
            class="block overflow-hidden rounded-md bg-muted outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
            :aria-label="producto.nombre"
        >
            <div class="aspect-square w-full">
                <ImagenMedio
                    v-if="producto.medio"
                    :medio="producto.medio"
                    sizes="(min-width: 1024px) 25vw, (min-width: 640px) 33vw, 50vw"
                    clase="h-full w-full transition-transform duration-(--duracion-base) group-hover:scale-[1.02]"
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
                    class="outline-none hover:underline focus-visible:underline"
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
