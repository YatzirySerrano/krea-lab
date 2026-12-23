<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import DocumentoCotizacion from '@/components/posventa/DocumentoCotizacion.vue';
import { documento, index, show } from '@/routes/admin/comercial/cotizaciones';
import type { BreadcrumbItem } from '@/types';
import type { Emisor } from '@/types/finanzas';
import type { CotizacionDetalle } from '@/types/posventa';

defineProps<{
    cotizacion: CotizacionDetalle;
    emisor: Emisor;
    leyenda: string;
}>();

defineOptions({
    layout: (p: { cotizacion: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Cotizaciones', href: index() },
            { title: p.cotizacion.folio, href: show(p.cotizacion.id) },
            { title: 'Documento', href: documento(p.cotizacion.id) },
        ] satisfies BreadcrumbItem[],
    }),
});
</script>

<template>
    <Head :title="`Cotización ${cotizacion.folio}`" />

    <DocumentoCotizacion
        :cotizacion="cotizacion"
        :emisor="emisor"
        :leyenda="leyenda"
    />
</template>
