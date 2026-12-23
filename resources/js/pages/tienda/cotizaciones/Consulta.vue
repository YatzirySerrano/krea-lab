<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import DocumentoCotizacion from '@/components/posventa/DocumentoCotizacion.vue';
import { tonoPosventa } from '@/components/posventa/estados';
import RespuestaCotizacion from '@/components/posventa/RespuestaCotizacion.vue';
import type { Emisor } from '@/types/finanzas';
import type { CotizacionDetalle } from '@/types/posventa';

/**
 * Consulta pública de una cotización mediante enlace firmado (sin sesión). Si sigue vigente y enviada, el cliente
 * puede aceptarla o rechazarla con enlaces firmados de la misma vigencia.
 */
defineProps<{
    cotizacion: CotizacionDetalle;
    acciones: { aceptar: string; rechazar: string } | null;
    emisor: Emisor;
    leyenda: string;
}>();

setLayoutProps({ compra: true, progresoLectura: false });
</script>

<template>
    <Head :title="`Cotización ${cotizacion.folio}`" />

    <div
        class="mx-auto flex w-full max-w-4xl flex-col gap-6 px-4 pt-[calc(var(--altura-encabezado)+2rem)] pb-16 sm:px-6"
    >
        <header
            class="flex flex-wrap items-center justify-between gap-3 print:hidden"
        >
            <h1 class="font-display text-3xl font-semibold tracking-tight">
                {{ cotizacion.titulo }}
            </h1>
            <IndicadorEstado
                :etiqueta="cotizacion.estado_etiqueta"
                :tono="tonoPosventa(cotizacion.estado)"
            />
        </header>

        <RespuestaCotizacion
            v-if="acciones"
            :url-aceptar="acciones.aceptar"
            :url-rechazar="acciones.rechazar"
        />

        <DocumentoCotizacion
            :cotizacion="cotizacion"
            :emisor="emisor"
            :leyenda="leyenda"
        />
    </div>
</template>
