<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Boxes, Plus } from '@lucide/vue';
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
    formatearCostoUnitario,
} from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/admin/inventario/materiales';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { MaterialFila } from '@/types/inventario';

const props = defineProps<{
    materiales: Paginador<MaterialFila>;
    filtros: {
        buscar: string;
        categoria: string;
        bajo_minimo: string;
        estado: string;
    };
    categorias: OpcionSelector[];
    puedeGestionar: boolean;
    puedeVerCostos: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Materiales', href: index() }],
    },
});

const opcionesExistencia: OpcionSelector[] = [
    { valor: '1', etiqueta: 'Bajo mínimo' },
];

const opcionesEstado: OpcionSelector[] = [
    { valor: 'activos', etiqueta: 'Activos' },
    { valor: 'inactivos', etiqueta: 'Inactivos' },
];

const hayFiltros = computed(() =>
    Object.values(props.filtros).some((valor) => valor !== ''),
);

const columnas = computed<ColumnaTabla[]>(() => [
    { clave: 'nombre', titulo: 'Material' },
    { clave: 'categoria', titulo: 'Categoría', ocultarEnMovil: true },
    { clave: 'existencia', titulo: 'Existencia', alineacion: 'derecha' },
    {
        clave: 'stock_minimo',
        titulo: 'Mínimo',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    ...(props.puedeVerCostos
        ? [
              {
                  clave: 'costo_promedio',
                  titulo: 'Costo promedio',
                  alineacion: 'derecha' as const,
                  ocultarEnMovil: true,
              },
          ]
        : []),
    { clave: 'activo', titulo: 'Estado' },
]);
</script>

<template>
    <Head title="Materiales" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Materiales"
            descripcion="Materiales, insumos y empaques con su unidad de medida, mínimos y existencia total."
        >
            <template v-if="puedeGestionar" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Nuevo material
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por nombre, SKU o marca"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.categoria"
                    :opciones="categorias"
                    etiqueta="Filtrar por categoría"
                    texto-todos="Todas las categorías"
                    @update:model-value="(categoria) => aplicar({ categoria })"
                />
                <SelectorFiltro
                    :model-value="filtros.bajo_minimo"
                    :opciones="opcionesExistencia"
                    etiqueta="Filtrar por existencia"
                    texto-todos="Cualquier existencia"
                    @update:model-value="
                        (bajo_minimo) => aplicar({ bajo_minimo })
                    "
                />
                <SelectorFiltro
                    :model-value="filtros.estado"
                    :opciones="opcionesEstado"
                    etiqueta="Filtrar por estado"
                    texto-todos="Todos los estados"
                    @update:model-value="(estado) => aplicar({ estado })"
                />
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="materiales.data"
                etiqueta="Listado de materiales"
            >
                <template #celda-nombre="{ fila }">
                    <div class="min-w-0">
                        <Link
                            :href="show(fila.id)"
                            class="font-medium text-foreground hover:underline"
                            >{{ fila.nombre }}</Link
                        >
                        <span class="block text-xs text-muted-foreground">
                            <span class="font-mono">{{ fila.sku }}</span>
                            <template v-if="fila.marca">
                                · {{ fila.marca }}</template
                            >
                        </span>
                    </div>
                </template>
                <template #celda-categoria="{ fila }">
                    {{ fila.categoria ?? '—' }}
                </template>
                <template #celda-existencia="{ fila }">
                    <span
                        :class="
                            fila.bajo_minimo ? 'text-warning-foreground' : ''
                        "
                        >{{ formatearCantidad(fila.existencia) }}</span
                    >
                    <span class="ml-1 text-xs text-muted-foreground">{{
                        fila.unidad
                    }}</span>
                    <span v-if="fila.bajo_minimo" class="sr-only">
                        (bajo mínimo)</span
                    >
                </template>
                <template #celda-stock_minimo="{ fila }">
                    {{ formatearCantidad(fila.stock_minimo) }}
                </template>
                <template #celda-costo_promedio="{ fila }">
                    {{ formatearCostoUnitario(fila.costo_promedio) }}
                    <span class="text-xs text-muted-foreground"
                        >/ {{ fila.unidad }}</span
                    >
                </template>
                <template #celda-activo="{ fila }">
                    <IndicadorEstado
                        v-if="fila.bajo_minimo && fila.activo"
                        etiqueta="Bajo mínimo"
                        tono="advertencia"
                    />
                    <IndicadorEstado
                        v-else
                        :etiqueta="fila.activo ? 'Activo' : 'Inactivo'"
                        :tono="fila.activo ? 'exito' : 'neutro'"
                    />
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Boxes"
                        :titulo="
                            hayFiltros
                                ? 'Ningún material coincide con los filtros'
                                : 'Aún no hay materiales'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Prueba con otra búsqueda o limpia los filtros.'
                                : 'Registra los materiales e insumos que compras y consumes.'
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="materiales" />
        </div>
    </div>
</template>
