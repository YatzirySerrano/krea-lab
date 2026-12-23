<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Undo2 } from '@lucide/vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { tonoPosventa } from '@/components/posventa/estados';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/admin/posventa/devoluciones';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { DevolucionFila } from '@/types/posventa';

defineProps<{
    devoluciones: Paginador<DevolucionFila>;
    filtros: { buscar: string; estado: string; origen: string };
    estados: OpcionSelector[];
    origenes: OpcionSelector[];
    puedeCrear: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Devoluciones', href: index() }] },
});

const columnas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'fecha', titulo: 'Solicitada' },
    { clave: 'venta', titulo: 'Venta' },
    { clave: 'cliente', titulo: 'Cliente', ocultarEnMovil: true },
    { clave: 'motivo', titulo: 'Motivo', ocultarEnMovil: true },
    { clave: 'origen', titulo: 'Origen', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'resolucion', titulo: 'Resolución', ocultarEnMovil: true },
];
</script>

<template>
    <Head title="Devoluciones" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Devoluciones"
            descripcion="Solicitudes del portal y capturas del ERP: autorización, recepción con inspección y resolución."
        >
            <template v-if="puedeCrear" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()"><Plus />Registrar devolución</Link>
                </Button>
            </template>
        </PageHeader>
        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por folio, venta o cliente"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.estado"
                    :opciones="estados"
                    etiqueta="Filtrar por estado"
                    texto-todos="Todos los estados"
                    @update:model-value="(estado) => aplicar({ estado })"
                />
                <SelectorFiltro
                    :model-value="filtros.origen"
                    :opciones="origenes"
                    etiqueta="Filtrar por origen"
                    texto-todos="Todos los orígenes"
                    @update:model-value="(origen) => aplicar({ origen })"
                />
            </template>
        </BarraFiltros>
        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="devoluciones.data"
                etiqueta="Devoluciones"
            >
                <template #celda-folio="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="font-mono font-medium hover:underline"
                        >{{ fila.folio }}</Link
                    >
                </template>
                <template #celda-venta="{ fila }">
                    <span class="font-mono">{{ fila.venta }}</span>
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonoPosventa(fila.estado)"
                    />
                </template>
                <template #celda-resolucion="{ fila }">{{
                    fila.resolucion ?? '—'
                }}</template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Undo2"
                        titulo="Sin devoluciones"
                        descripcion="Las solicitudes del portal y las capturadas aquí aparecerán en esta bandeja."
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="devoluciones" />
        </div>
    </div>
</template>
