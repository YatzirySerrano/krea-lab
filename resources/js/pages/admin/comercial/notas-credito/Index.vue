<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { FileMinus } from '@lucide/vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { index, show } from '@/routes/admin/comercial/notas-credito';
import { show as ventaShow } from '@/routes/admin/comercial/ventas';
import type { ColumnaTabla, Paginador } from '@/types';

type NotaFila = {
    id: number;
    folio: string;
    fecha: string | null;
    venta: string;
    venta_id: number;
    cliente: string;
    motivo: string;
    total_centavos: number;
};

defineProps<{ notas: Paginador<NotaFila>; filtros: { buscar: string } }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Notas de crédito', href: index() }] },
});

const columnas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'venta', titulo: 'Venta' },
    { clave: 'cliente', titulo: 'Cliente', ocultarEnMovil: true },
    { clave: 'motivo', titulo: 'Motivo' },
    { clave: 'total_centavos', titulo: 'Total', alineacion: 'derecha' },
];
</script>

<template>
    <Head title="Notas de crédito" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Notas de crédito"
            descripcion="Devoluciones y bonificaciones sobre ventas reconocidas. No son CFDI."
        />
        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por folio"
        />
        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="notas.data"
                etiqueta="Notas de crédito"
            >
                <template #celda-folio="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="font-mono font-medium hover:underline"
                        >{{ fila.folio }}</Link
                    >
                </template>
                <template #celda-venta="{ fila }">
                    <Link
                        :href="ventaShow(fila.venta_id)"
                        class="font-mono hover:underline"
                        >{{ fila.venta }}</Link
                    >
                </template>
                <template #celda-total_centavos="{ fila }">{{
                    formatearCentavos(fila.total_centavos)
                }}</template>
                <template #vacio>
                    <EstadoVacio
                        :icono="FileMinus"
                        titulo="Aún no hay notas de crédito"
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="notas" />
        </div>
    </div>
</template>
