<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ClipboardList, Plus } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { tonoEstadoOrden } from '@/components/compras/estadoOrden';
import { formatearCentavos } from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create, index, show } from '@/routes/admin/compras/ordenes';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { OrdenCompraFila } from '@/types/compras';

const props = defineProps<{
    ordenes: Paginador<OrdenCompraFila>;
    filtros: {
        buscar: string;
        estado: string;
        proveedor: string;
        desde: string;
        hasta: string;
    };
    estados: OpcionSelector[];
    proveedores: OpcionSelector[];
    puedeCrear: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Órdenes de compra', href: index() }],
    },
});

const hayFiltros = computed(() =>
    Object.values(props.filtros).some((valor) => valor !== ''),
);

const columnas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'proveedor', titulo: 'Proveedor' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'fecha_emision', titulo: 'Emisión', ocultarEnMovil: true },
    {
        clave: 'fecha_esperada',
        titulo: 'Entrega esperada',
        ocultarEnMovil: true,
    },
    { clave: 'almacen', titulo: 'Almacén', ocultarEnMovil: true },
    { clave: 'total_centavos', titulo: 'Total', alineacion: 'derecha' },
];

function valorFecha(evento: Event): string {
    return (evento.target as HTMLInputElement).value;
}
</script>

<template>
    <Head title="Órdenes de compra" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Órdenes de compra"
            descripcion="Compromisos de compra con proveedores. Una orden no es un egreso: el inventario y la cuenta por pagar nacen al recibir."
        >
            <template v-if="puedeCrear" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Nueva orden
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
                    :model-value="filtros.proveedor"
                    :opciones="proveedores"
                    etiqueta="Filtrar por proveedor"
                    texto-todos="Todos los proveedores"
                    @update:model-value="(proveedor) => aplicar({ proveedor })"
                />
                <label
                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                >
                    Desde
                    <Input
                        type="date"
                        :model-value="filtros.desde"
                        class="h-8 w-36 md:text-compacto"
                        aria-label="Emitidas desde"
                        @change="
                            (e: Event) => aplicar({ desde: valorFecha(e) })
                        "
                    />
                </label>
                <label
                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                >
                    Hasta
                    <Input
                        type="date"
                        :model-value="filtros.hasta"
                        class="h-8 w-36 md:text-compacto"
                        aria-label="Emitidas hasta"
                        @change="
                            (e: Event) => aplicar({ hasta: valorFecha(e) })
                        "
                    />
                </label>
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="ordenes.data"
                etiqueta="Órdenes de compra"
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
                        :tono="tonoEstadoOrden(fila.estado)"
                    />
                </template>
                <template #celda-total_centavos="{ fila }">
                    {{ formatearCentavos(fila.total_centavos) }}
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="ClipboardList"
                        :titulo="
                            hayFiltros
                                ? 'Ninguna orden coincide con los filtros'
                                : 'Aún no hay órdenes de compra'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Prueba con otros filtros o límpialos.'
                                : undefined
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="ordenes" />
        </div>
    </div>
</template>
