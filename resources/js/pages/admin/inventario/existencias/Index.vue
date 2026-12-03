<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { PackageSearch } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import {
    esNegativo,
    formatearCantidad,
    formatearCentavos,
    formatearCostoUnitario,
} from '@/components/inventario/formato';
import { index } from '@/routes/admin/inventario/existencias';
import { show as materialShow } from '@/routes/admin/inventario/materiales';
import { index as movimientosIndex } from '@/routes/admin/inventario/movimientos';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { AlmacenColumna, ExistenciaFila } from '@/types/inventario';

const props = defineProps<{
    articulos: Paginador<ExistenciaFila>;
    totales: { articulos: number; valor_centavos: number | null };
    almacenes: AlmacenColumna[];
    filtros: {
        buscar: string;
        almacen: string;
        tipo: string;
        bajo_minimo: string;
    };
    tipos: { valor: string; etiqueta: string }[];
    puedeVerCostos: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Existencias', href: index() }],
    },
});

const opcionesAlmacen = computed<OpcionSelector[]>(() =>
    props.almacenes.map((almacen) => ({
        valor: String(almacen.id),
        etiqueta: almacen.nombre,
    })),
);

const opcionesExistencia: OpcionSelector[] = [
    { valor: '1', etiqueta: 'Bajo mínimo' },
];

const almacenFiltrado = computed(
    () =>
        props.almacenes.find(
            (almacen) => String(almacen.id) === props.filtros.almacen,
        ) ?? null,
);

const hayFiltros = computed(() =>
    Object.values(props.filtros).some((valor) => valor !== ''),
);

const columnas = computed<ColumnaTabla[]>(() => [
    { clave: 'nombre', titulo: 'Artículo' },
    ...(almacenFiltrado.value
        ? []
        : props.almacenes.map((almacen) => ({
              clave: `alm_${almacen.id}`,
              titulo: almacen.clave,
              alineacion: 'derecha' as const,
              ocultarEnMovil: true,
          }))),
    {
        clave: 'existencia',
        titulo: almacenFiltrado.value
            ? `Existencia en ${almacenFiltrado.value.nombre}`
            : 'Total',
        alineacion: 'derecha',
    },
    {
        clave: 'reservada',
        titulo: 'Reservada',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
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
              {
                  clave: 'valor_centavos',
                  titulo: 'Valor',
                  alineacion: 'derecha' as const,
              },
          ]
        : []),
]);

type FilaTabla = ExistenciaFila & Record<`alm_${number}`, string>;

const filas = computed<FilaTabla[]>(() =>
    props.articulos.data.map((fila) => {
        const porAlmacen = Object.fromEntries(
            props.almacenes.map((almacen) => {
                const cantidad = fila.por_almacen[String(almacen.id)];

                return [
                    `alm_${almacen.id}`,
                    cantidad === undefined ? '—' : formatearCantidad(cantidad),
                ];
            }),
        );

        return { ...fila, ...porAlmacen } as FilaTabla;
    }),
);
</script>

<template>
    <Head title="Existencias" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Existencias"
            descripcion="Existencias consolidadas de materiales y productos con inventario, por almacén."
        />

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por nombre o SKU"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.almacen"
                    :opciones="opcionesAlmacen"
                    etiqueta="Filtrar por almacén"
                    texto-todos="Todos los almacenes"
                    @update:model-value="(almacen) => aplicar({ almacen })"
                />
                <SelectorFiltro
                    :model-value="filtros.tipo"
                    :opciones="tipos"
                    etiqueta="Filtrar por tipo de artículo"
                    texto-todos="Materiales y productos"
                    @update:model-value="(tipo) => aplicar({ tipo })"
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
            </template>
        </BarraFiltros>

        <div class="flex flex-col gap-3 px-0 md:px-6">
            <dl
                class="flex flex-wrap gap-x-8 gap-y-2 border-y bg-surface px-4 py-2.5 text-compacto md:rounded-md md:border"
            >
                <div>
                    <dt class="text-xs text-muted-foreground">Artículos</dt>
                    <dd class="font-medium" data-numerico>
                        {{ formatearCantidad(String(totales.articulos)) }}
                    </dd>
                </div>
                <div v-if="totales.valor_centavos !== null">
                    <dt class="text-xs text-muted-foreground">
                        Valor del inventario{{
                            almacenFiltrado
                                ? ` en ${almacenFiltrado.nombre}`
                                : ''
                        }}
                    </dt>
                    <dd class="font-medium" data-numerico>
                        {{ formatearCentavos(totales.valor_centavos) }}
                    </dd>
                </div>
                <p
                    v-if="totales.valor_centavos !== null"
                    class="self-end text-xs text-muted-foreground"
                >
                    Existencia × costo promedio ponderado; totales del conjunto
                    filtrado completo.
                </p>
            </dl>

            <DataTable
                :columnas="columnas"
                :filas="filas"
                etiqueta="Existencias por artículo"
            >
                <template #celda-nombre="{ fila }">
                    <div class="min-w-0">
                        <Link
                            v-if="fila.material_id"
                            :href="materialShow(fila.material_id)"
                            class="font-medium text-foreground hover:underline"
                            >{{ fila.nombre }}</Link
                        >
                        <Link
                            v-else
                            :href="
                                movimientosIndex({
                                    query: { articulo: fila.id },
                                })
                            "
                            class="font-medium text-foreground hover:underline"
                            >{{ fila.nombre }}</Link
                        >
                        <span class="block text-xs text-muted-foreground">
                            <span v-if="fila.sku" class="font-mono">{{
                                fila.sku
                            }}</span>
                            · {{ fila.tipo }}
                            <template v-if="!fila.activo"> · Inactivo</template>
                        </span>
                    </div>
                </template>
                <template #celda-existencia="{ fila }">
                    <span
                        class="font-medium"
                        :class="
                            esNegativo(fila.existencia)
                                ? 'text-danger-foreground'
                                : ''
                        "
                        >{{ formatearCantidad(fila.existencia) }}</span
                    >
                    <span class="ml-1 text-xs text-muted-foreground">{{
                        fila.unidad
                    }}</span>
                </template>
                <template #celda-reservada="{ fila }">
                    {{ formatearCantidad(fila.reservada) }}
                </template>
                <template #celda-stock_minimo="{ fila }">
                    <IndicadorEstado
                        v-if="fila.bajo_minimo"
                        :etiqueta="`Bajo mínimo (${formatearCantidad(fila.stock_minimo)})`"
                        tono="advertencia"
                    />
                    <span v-else>{{
                        formatearCantidad(fila.stock_minimo)
                    }}</span>
                </template>
                <template #celda-costo_promedio="{ fila }">
                    {{ formatearCostoUnitario(fila.costo_promedio) }}
                </template>
                <template #celda-valor_centavos="{ fila }">
                    {{ formatearCentavos(fila.valor_centavos) }}
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="PackageSearch"
                        :titulo="
                            hayFiltros
                                ? 'Ningún artículo coincide con los filtros'
                                : 'Aún no hay artículos con inventario'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Prueba con otra búsqueda o limpia los filtros.'
                                : 'Registra materiales o productos con control de inventario.'
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="articulos" />
        </div>
    </div>
</template>
