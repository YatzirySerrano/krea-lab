<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { PackageCheck } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { Input } from '@/components/ui/input';
import { show as ordenShow } from '@/routes/admin/compras/ordenes';
import { index, show } from '@/routes/admin/compras/recepciones';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { RecepcionFila } from '@/types/compras';

const props = defineProps<{
    recepciones: Paginador<RecepcionFila>;
    filtros: {
        buscar: string;
        almacen: string;
        proveedor: string;
        desde: string;
        hasta: string;
    };
    almacenes: OpcionSelector[];
    proveedores: OpcionSelector[];
    puedeVerOrden: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Recepciones', href: index() }],
    },
});

const hayFiltros = computed(() =>
    Object.values(props.filtros).some((valor) => valor !== ''),
);

const columnas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'orden_folio', titulo: 'Orden de compra' },
    { clave: 'proveedor', titulo: 'Proveedor', ocultarEnMovil: true },
    { clave: 'almacen', titulo: 'Almacén', ocultarEnMovil: true },
    { clave: 'receptor', titulo: 'Recibió', ocultarEnMovil: true },
    { clave: 'lineas', titulo: 'Partidas', alineacion: 'derecha' },
];

function valorFecha(evento: Event): string {
    return (evento.target as HTMLInputElement).value;
}
</script>

<template>
    <Head title="Recepciones" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Recepciones"
            descripcion="Mercancía recibida de todas las órdenes de compra. Cada recepción generó sus entradas de inventario."
        />

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por folio de recepción u orden"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.proveedor"
                    :opciones="proveedores"
                    etiqueta="Filtrar por proveedor"
                    texto-todos="Todos los proveedores"
                    @update:model-value="(proveedor) => aplicar({ proveedor })"
                />
                <SelectorFiltro
                    :model-value="filtros.almacen"
                    :opciones="almacenes"
                    etiqueta="Filtrar por almacén"
                    texto-todos="Todos los almacenes"
                    @update:model-value="(almacen) => aplicar({ almacen })"
                />
                <label
                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                >
                    Desde
                    <Input
                        type="date"
                        :model-value="filtros.desde"
                        class="h-8 w-36 md:text-compacto"
                        aria-label="Recibidas desde"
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
                        aria-label="Recibidas hasta"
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
                :filas="recepciones.data"
                etiqueta="Recepciones"
            >
                <template #celda-folio="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="font-mono font-medium text-foreground hover:underline"
                        >{{ fila.folio }}</Link
                    >
                </template>
                <template #celda-orden_folio="{ fila }">
                    <Link
                        v-if="puedeVerOrden"
                        :href="ordenShow(fila.orden_id)"
                        class="font-mono hover:underline"
                        >{{ fila.orden_folio }}</Link
                    >
                    <span v-else class="font-mono">{{ fila.orden_folio }}</span>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="PackageCheck"
                        :titulo="
                            hayFiltros
                                ? 'Sin recepciones con esos filtros'
                                : 'Aún no hay recepciones'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Ajusta o limpia los filtros.'
                                : 'Las recepciones se registran desde una orden de compra enviada.'
                        "
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="recepciones" />
        </div>
    </div>
</template>
