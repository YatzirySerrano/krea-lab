<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus, ShoppingBag } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { tonoEstado } from '@/components/finanzas/estados';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/admin/comercial/pedidos';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { PedidoFila } from '@/types/comercial';

const props = defineProps<{
    pedidos: Paginador<PedidoFila>;
    filtros: {
        buscar: string;
        estado: string;
        estado_pago: string;
        canal: string;
    };
    estados: OpcionSelector[];
    estadosPago: OpcionSelector[];
    canales: OpcionSelector[];
    puedeCrear: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Pedidos', href: index() }] },
});

const hayFiltros = computed(() =>
    Object.values(props.filtros).some((v) => v !== ''),
);

const columnas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'cliente', titulo: 'Cliente' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'estado_pago', titulo: 'Pago' },
    {
        clave: 'estado_entrega_etiqueta',
        titulo: 'Entrega',
        ocultarEnMovil: true,
    },
    { clave: 'canal', titulo: 'Canal', ocultarEnMovil: true },
    { clave: 'fecha', titulo: 'Creado', ocultarEnMovil: true },
    { clave: 'total_centavos', titulo: 'Total', alineacion: 'derecha' },
];
</script>

<template>
    <Head title="Pedidos" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Pedidos"
            descripcion="Un pedido no es una venta: el ingreso se reconoce al entregar. Los cobros previos son anticipos."
        >
            <template v-if="puedeCrear" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Nuevo pedido
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por folio o cliente"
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
                    :model-value="filtros.estado_pago"
                    :opciones="estadosPago"
                    etiqueta="Filtrar por estado de pago"
                    texto-todos="Cualquier pago"
                    @update:model-value="
                        (estado_pago) => aplicar({ estado_pago })
                    "
                />
                <SelectorFiltro
                    :model-value="filtros.canal"
                    :opciones="canales"
                    etiqueta="Filtrar por canal"
                    texto-todos="Todos los canales"
                    @update:model-value="(canal) => aplicar({ canal })"
                />
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="pedidos.data"
                etiqueta="Pedidos"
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
                        :tono="tonoEstado(fila.estado)"
                    />
                </template>
                <template #celda-estado_pago="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_pago_etiqueta"
                        :tono="tonoEstado(fila.estado_pago)"
                    />
                </template>
                <template #celda-total_centavos="{ fila }">
                    <span data-numerico>{{
                        formatearCentavos(fila.total_centavos)
                    }}</span>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="ShoppingBag"
                        :titulo="
                            hayFiltros
                                ? 'Ningún pedido coincide con los filtros'
                                : 'Aún no hay pedidos'
                        "
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="pedidos" />
        </div>
    </div>
</template>
