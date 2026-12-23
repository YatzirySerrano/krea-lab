<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus, ShieldCheck } from '@lucide/vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { tonoPosventa } from '@/components/posventa/estados';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/admin/posventa/garantias';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { ReclamacionFila } from '@/types/posventa';

defineProps<{
    reclamaciones: Paginador<ReclamacionFila>;
    filtros: { buscar: string; estado: string };
    estados: OpcionSelector[];
    puedeCrear: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Garantías', href: index() }] },
});

const columnas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'producto', titulo: 'Producto' },
    { clave: 'cliente', titulo: 'Cliente', ocultarEnMovil: true },
    { clave: 'origen', titulo: 'Origen', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'resolucion', titulo: 'Resolución', ocultarEnMovil: true },
];
</script>

<template>
    <Head title="Garantías" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Garantías"
            descripcion="Reclamaciones de garantía: diagnóstico, resolución y seguimiento."
        >
            <template v-if="puedeCrear" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()"><Plus />Registrar reclamación</Link>
                </Button>
            </template>
        </PageHeader>
        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por folio, producto o cliente"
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
                :filas="reclamaciones.data"
                etiqueta="Reclamaciones de garantía"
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
                <template #celda-resolucion="{ fila }">{{
                    fila.resolucion ?? '—'
                }}</template>
                <template #vacio>
                    <EstadoVacio
                        :icono="ShieldCheck"
                        titulo="Sin reclamaciones"
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="reclamaciones" />
        </div>
    </div>
</template>
