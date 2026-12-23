<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { tonoPosventa } from '@/components/posventa/estados';
import { show } from '@/routes/cuenta/cotizaciones';
import type { CotizacionFila } from '@/types/posventa';

defineProps<{ cotizaciones: CotizacionFila[] }>();
</script>

<template>
    <Head title="Mis cotizaciones" />

    <div class="flex flex-col gap-6">
        <header class="space-y-1">
            <h1 class="font-display text-3xl font-semibold tracking-tight">
                Mis cotizaciones
            </h1>
            <p class="text-sm text-muted-foreground">
                Revisa, acepta o rechaza las propuestas que te enviamos.
            </p>
        </header>

        <ul class="divide-y rounded-md border bg-surface">
            <li v-for="cotizacion in cotizaciones" :key="cotizacion.id">
                <Link
                    :href="show(cotizacion.id)"
                    class="group flex items-center justify-between gap-3 px-4 py-3 text-sm transition-colors duration-(--duracion-rapida) outline-none hover:bg-accent/60 focus-visible:bg-accent/60"
                >
                    <span>
                        <span class="block font-medium">{{
                            cotizacion.titulo
                        }}</span>
                        <span class="block text-muted-foreground"
                            >{{ cotizacion.folio }} · vigente hasta
                            {{ cotizacion.vigente_hasta }}</span
                        >
                    </span>
                    <span class="flex items-center gap-3">
                        <span data-numerico>{{
                            formatearCentavos(cotizacion.total_centavos)
                        }}</span>
                        <IndicadorEstado
                            :etiqueta="cotizacion.estado_etiqueta"
                            :tono="tonoPosventa(cotizacion.estado)"
                        />
                        <ArrowRight
                            class="size-4 text-muted-foreground transition-transform duration-(--duracion-rapida) group-hover:translate-x-0.5"
                        />
                    </span>
                </Link>
            </li>
            <li
                v-if="cotizaciones.length === 0"
                class="px-4 py-6 text-center text-sm text-muted-foreground"
            >
                No tienes cotizaciones.
            </li>
        </ul>
    </div>
</template>
