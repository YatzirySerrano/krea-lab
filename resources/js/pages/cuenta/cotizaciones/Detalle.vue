<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import DocumentoCotizacion from '@/components/posventa/DocumentoCotizacion.vue';
import { tonoPosventa } from '@/components/posventa/estados';
import LineaTiempo from '@/components/posventa/LineaTiempo.vue';
import RespuestaCotizacion from '@/components/posventa/RespuestaCotizacion.vue';
import { aceptar, index, rechazar } from '@/routes/cuenta/cotizaciones';
import type { Emisor } from '@/types/finanzas';
import type { CotizacionDetalle, EventoPosventa } from '@/types/posventa';

defineProps<{
    cotizacion: CotizacionDetalle;
    eventos: EventoPosventa[];
    puedeResponder: boolean;
    emisor: Emisor;
    leyenda: string;
}>();
</script>

<template>
    <Head :title="`Cotización ${cotizacion.folio}`" />

    <div class="flex flex-col gap-6">
        <header class="space-y-2 print:hidden">
            <Link
                :href="index()"
                class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                ><ArrowLeft class="size-4" />Mis cotizaciones</Link
            >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="font-display text-3xl font-semibold tracking-tight">
                    {{ cotizacion.titulo }}
                </h1>
                <IndicadorEstado
                    :etiqueta="cotizacion.estado_etiqueta"
                    :tono="tonoPosventa(cotizacion.estado)"
                />
            </div>
        </header>

        <RespuestaCotizacion
            v-if="puedeResponder"
            :url-aceptar="aceptar.url(cotizacion.id)"
            :url-rechazar="rechazar.url(cotizacion.id)"
        />

        <DocumentoCotizacion
            :cotizacion="cotizacion"
            :emisor="emisor"
            :leyenda="leyenda"
        />

        <div class="print:hidden">
            <LineaTiempo :eventos="eventos" :compacto="false" />
        </div>
    </div>
</template>
