<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ListChecks, Plus } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { tonoEstadoSolicitud } from '@/components/compras/estadoSolicitud';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/admin/compras/solicitudes';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { SolicitudCompraFila } from '@/types/compras';
import type { OpcionSelectorAlmacen } from '@/types/inventario';

const props = defineProps<{
    solicitudes: Paginador<SolicitudCompraFila>;
    filtros: {
        buscar: string;
        estado: string;
        almacen: string;
    };
    estados: OpcionSelector[];
    almacenes: OpcionSelectorAlmacen[];
    puedeCrear: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Solicitudes de compra', href: index() }],
    },
});

const hayFiltros = computed(() =>
    Object.values(props.filtros).some((valor) => valor !== ''),
);

const opcionesAlmacen = computed<OpcionSelector[]>(() =>
    props.almacenes.map(({ valor, etiqueta }) => ({ valor, etiqueta })),
);

const columnas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'almacen', titulo: 'Almacén' },
    {
        clave: 'fecha_requerida',
        titulo: 'Requerida para',
        ocultarEnMovil: true,
    },
    { clave: 'solicitante', titulo: 'Solicitó', ocultarEnMovil: true },
    { clave: 'lineas', titulo: 'Artículos', alineacion: 'derecha' },
    {
        clave: 'cotizaciones',
        titulo: 'Cotizaciones',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'creada', titulo: 'Registrada', ocultarEnMovil: true },
];
</script>

<template>
    <Head title="Solicitudes de compra" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Solicitudes de compra"
            descripcion="Necesidades internas de compra. Se envían a aprobación y, aprobadas, se cotizan o se convierten en orden de compra."
        >
            <template v-if="puedeCrear" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Nueva solicitud
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por folio"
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
                    :model-value="filtros.almacen"
                    :opciones="opcionesAlmacen"
                    etiqueta="Filtrar por almacén"
                    texto-todos="Todos los almacenes"
                    @update:model-value="(almacen) => aplicar({ almacen })"
                />
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="solicitudes.data"
                etiqueta="Solicitudes de compra"
            >
                <template #celda-folio="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="font-mono font-medium text-foreground hover:underline"
                        >{{ fila.folio }}</Link
                    >
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonoEstadoSolicitud(fila.estado)"
                    />
                </template>
                <template #celda-fecha_requerida="{ fila }">
                    {{ fila.fecha_requerida ?? '—' }}
                </template>
                <template #celda-solicitante="{ fila }">
                    {{ fila.solicitante ?? '—' }}
                </template>
                <template #celda-creada="{ fila }">
                    {{ fila.creada ?? '—' }}
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="ListChecks"
                        :titulo="
                            hayFiltros
                                ? 'Ninguna solicitud coincide con los filtros'
                                : 'Aún no hay solicitudes de compra'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Prueba con otros filtros o límpialos.'
                                : undefined
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="solicitudes" />
        </div>
    </div>
</template>
