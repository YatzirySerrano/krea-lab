<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Factory, Plus } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import {
    formatearCantidad,
    formatearCentavos,
} from '@/components/inventario/formato';
import { tonoEstadoOrden } from '@/components/produccion/ordenes';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/admin/produccion/ordenes';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { OrdenProduccionFila } from '@/types/produccion';

const props = defineProps<{
    ordenes: Paginador<OrdenProduccionFila>;
    filtros: { buscar: string; estado: string; origen: string };
    estados: OpcionSelector[];
    origenes: OpcionSelector[];
    permisos: { crear: boolean; verCostos: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Órdenes de producción', href: index() }],
    },
});

const hayFiltros = computed(
    () =>
        props.filtros.buscar !== '' ||
        props.filtros.estado !== '' ||
        props.filtros.origen !== '',
);

const columnas = computed<ColumnaTabla[]>(() => [
    { clave: 'folio', titulo: 'Orden' },
    { clave: 'producto', titulo: 'Producto', ocultarEnMovil: true },
    { clave: 'cantidad', titulo: 'Cantidad', alineacion: 'derecha' },
    { clave: 'maquina', titulo: 'Máquina', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    ...(props.permisos.verCostos
        ? [
              {
                  clave: 'costo',
                  titulo: 'Costo real',
                  alineacion: 'derecha' as const,
                  ocultarEnMovil: true,
              },
          ]
        : []),
]);
</script>

<template>
    <Head title="Órdenes de producción" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Órdenes de producción"
            descripcion="Fabricación para pedidos y para stock. Al planificar se congelan la receta y el costo estándar."
        >
            <template v-if="permisos.crear" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Orden para stock
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por folio, producto o pedido"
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
                :filas="ordenes.data"
                etiqueta="Listado de órdenes de producción"
            >
                <template #celda-folio="{ fila }">
                    <div class="min-w-0">
                        <Link
                            :href="show(fila.id)"
                            class="font-mono font-medium text-foreground hover:underline"
                            >{{ fila.folio }}</Link
                        >
                        <span class="block text-xs text-muted-foreground"
                            >{{ fila.origen_etiqueta
                            }}{{ fila.pedido ? ` · ${fila.pedido}` : '' }} ·
                            Prioridad {{ fila.prioridad_etiqueta }}</span
                        >
                    </div>
                </template>
                <template #celda-producto="{ fila }">
                    <div class="min-w-0">
                        <span class="block">{{ fila.producto }}</span>
                        <span
                            v-if="fila.variante"
                            class="block text-xs text-muted-foreground"
                            >{{ fila.variante }}</span
                        >
                    </div>
                </template>
                <template #celda-cantidad="{ fila }">
                    <span class="tabular-nums">
                        {{ formatearCantidad(fila.cantidad_aprobada) }} /
                        {{ formatearCantidad(fila.cantidad_planeada) }}
                    </span>
                </template>
                <template #celda-maquina="{ fila }">
                    <span class="text-compacto">{{ fila.maquina ?? '—' }}</span>
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonoEstadoOrden(fila.estado)"
                    />
                </template>
                <template #celda-costo="{ fila }">
                    <span class="tabular-nums">{{
                        fila.costo_real_total_centavos
                            ? formatearCentavos(fila.costo_real_total_centavos)
                            : '—'
                    }}</span>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Factory"
                        :titulo="
                            hayFiltros
                                ? 'Ninguna orden coincide con los filtros'
                                : 'Aún no hay órdenes de producción'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Prueba con otra búsqueda o limpia los filtros.'
                                : 'Las órdenes se crean desde las líneas de pedido fabricables o para stock.'
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="ordenes" />
        </div>
    </div>
</template>
