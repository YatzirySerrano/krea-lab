<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { FileSpreadsheet, Plus } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { tonoEstadoCotizacion } from '@/components/compras/estadoCotizacion';
import { formatearCentavos } from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/admin/compras/cotizaciones';
import { show as ordenShow } from '@/routes/admin/compras/ordenes';
import { show as solicitudShow } from '@/routes/admin/compras/solicitudes';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { CotizacionProveedorFila } from '@/types/compras';

const props = defineProps<{
    verPrecios: boolean;
    cotizaciones: Paginador<CotizacionProveedorFila>;
    filtros: {
        buscar: string;
        estado: string;
        proveedor: string;
    };
    estados: OpcionSelector[];
    proveedores: OpcionSelector[];
    puedeRegistrar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Cotizaciones de proveedor', href: index() }],
    },
});

const hayFiltros = computed(() =>
    Object.values(props.filtros).some((valor) => valor !== ''),
);

const columnas = computed<ColumnaTabla[]>(() => [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'proveedor', titulo: 'Proveedor' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'fecha_cotizacion', titulo: 'Fecha', ocultarEnMovil: true },
    { clave: 'vigente_hasta', titulo: 'Vigencia' },
    { clave: 'solicitud', titulo: 'Solicitud', ocultarEnMovil: true },
    { clave: 'orden', titulo: 'Orden', ocultarEnMovil: true },
    ...(props.verPrecios
        ? [
              {
                  clave: 'total_centavos',
                  titulo: 'Total',
                  alineacion: 'derecha',
              } satisfies ColumnaTabla,
          ]
        : []),
]);
</script>

<template>
    <Head title="Cotizaciones de proveedor" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Cotizaciones de proveedor"
            descripcion="Precios ofertados por proveedores, con su vigencia. Se comparan por solicitud y la ganadora genera la orden de compra."
        >
            <template v-if="puedeRegistrar" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Registrar cotización
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por folio o referencia del proveedor"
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
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="cotizaciones.data"
                etiqueta="Cotizaciones de proveedor"
            >
                <template #celda-folio="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="font-mono font-medium text-foreground hover:underline"
                        >{{ fila.folio }}</Link
                    >
                    <span
                        v-if="fila.referencia_proveedor"
                        class="block text-xs text-muted-foreground"
                        >Ref. {{ fila.referencia_proveedor }}</span
                    >
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonoEstadoCotizacion(fila.estado)"
                    />
                </template>
                <template #celda-vigente_hasta="{ fila }">
                    <span
                        :class="fila.vigente ? '' : 'text-danger-foreground'"
                        >{{ fila.vigente_hasta ?? 'Sin fecha límite' }}</span
                    >
                    <span
                        v-if="!fila.vigente"
                        class="block text-xs text-danger-foreground"
                        >Vencida</span
                    >
                </template>
                <template #celda-solicitud="{ fila }">
                    <Link
                        v-if="fila.solicitud"
                        :href="solicitudShow(fila.solicitud.id)"
                        class="font-mono hover:underline"
                        >{{ fila.solicitud.folio }}</Link
                    >
                    <span v-else class="text-muted-foreground">—</span>
                </template>
                <template #celda-orden="{ fila }">
                    <Link
                        v-if="fila.orden"
                        :href="ordenShow(fila.orden.id)"
                        class="font-mono hover:underline"
                        >{{ fila.orden.folio }}</Link
                    >
                    <span v-else class="text-muted-foreground">—</span>
                </template>
                <template #celda-total_centavos="{ fila }">
                    {{ formatearCentavos(fila.total_centavos) }}
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="FileSpreadsheet"
                        :titulo="
                            hayFiltros
                                ? 'Ninguna cotización coincide con los filtros'
                                : 'Aún no hay cotizaciones registradas'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Prueba con otros filtros o límpialos.'
                                : undefined
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="cotizaciones" />
        </div>
    </div>
</template>
