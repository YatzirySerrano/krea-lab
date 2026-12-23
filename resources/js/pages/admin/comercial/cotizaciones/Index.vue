<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { FileText, Plus } from '@lucide/vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { tonoPosventa } from '@/components/posventa/estados';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/admin/comercial/cotizaciones';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { CotizacionFila } from '@/types/posventa';

defineProps<{
    cotizaciones: Paginador<CotizacionFila>;
    filtros: { buscar: string; estado: string };
    estados: OpcionSelector[];
    puedeCrear: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Cotizaciones', href: index() }] },
});

const columnas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'titulo', titulo: 'Título' },
    { clave: 'cliente', titulo: 'Cliente', ocultarEnMovil: true },
    { clave: 'vigente_hasta', titulo: 'Vigente hasta', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'total_centavos', titulo: 'Total', alineacion: 'derecha' },
];
</script>

<template>
    <Head title="Cotizaciones" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Cotizaciones"
            descripcion="Propuestas a clientes con versiones, envío por enlace firmado y conversión a pedido."
        >
            <template v-if="puedeCrear" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()"><Plus />Nueva cotización</Link>
                </Button>
            </template>
        </PageHeader>
        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por folio, título o cliente"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.estado"
                    :opciones="estados"
                    etiqueta="Filtrar por estado"
                    texto-todos="Todos los estados"
                    @update:model-value="(estado) => aplicar({ estado })"
                />
            </template>
        </BarraFiltros>
        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="cotizaciones.data"
                etiqueta="Cotizaciones"
            >
                <template #celda-folio="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="font-mono font-medium hover:underline"
                        >{{ fila.folio }}</Link
                    >
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonoPosventa(fila.estado)"
                    />
                </template>
                <template #celda-total_centavos="{ fila }">{{
                    formatearCentavos(fila.total_centavos)
                }}</template>
                <template #vacio>
                    <EstadoVacio :icono="FileText" titulo="Sin cotizaciones" />
                </template>
            </DataTable>
            <Paginacion :paginador="cotizaciones" />
        </div>
    </div>
</template>
