<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeftRight, History, SlidersHorizontal, X } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import {
    esNegativo,
    formatearCantidad,
    formatearCentavos,
    formatearCostoUnitario,
} from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { show as recepcionShow } from '@/routes/admin/compras/recepciones';
import { create as ajusteCreate } from '@/routes/admin/inventario/ajustes';
import { show as materialShow } from '@/routes/admin/inventario/materiales';
import { index } from '@/routes/admin/inventario/movimientos';
import { create as transferenciaCreate } from '@/routes/admin/inventario/transferencias';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { MovimientoFila } from '@/types/inventario';

const props = defineProps<{
    movimientos: Paginador<MovimientoFila>;
    filtros: {
        buscar: string;
        tipo: string;
        almacen: string;
        articulo: string;
        desde: string;
        hasta: string;
    };
    articuloFiltrado: { id: number; nombre: string } | null;
    tipos: OpcionSelector[];
    almacenes: OpcionSelector[];
    permisos: { ajustar: boolean; transferir: boolean; verCostos: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Movimientos', href: index() }],
    },
});

const hayFiltros = computed(() =>
    Object.values(props.filtros).some((valor) => valor !== ''),
);

const consultaArticulo = computed(() =>
    props.articuloFiltrado
        ? { query: { articulo: props.articuloFiltrado.id } }
        : undefined,
);

const columnas = computed<ColumnaTabla[]>(() => [
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'articulo', titulo: 'Artículo' },
    { clave: 'tipo_etiqueta', titulo: 'Movimiento' },
    { clave: 'almacen', titulo: 'Almacén', ocultarEnMovil: true },
    { clave: 'cantidad', titulo: 'Cantidad', alineacion: 'derecha' },
    {
        clave: 'saldo',
        titulo: 'Saldo almacén',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    ...(props.permisos.verCostos
        ? [
              {
                  clave: 'costo_unitario',
                  titulo: 'Costo unitario',
                  alineacion: 'derecha' as const,
                  ocultarEnMovil: true,
              },
              {
                  clave: 'costo_total_centavos',
                  titulo: 'Importe',
                  alineacion: 'derecha' as const,
                  ocultarEnMovil: true,
              },
          ]
        : []),
    { clave: 'motivo', titulo: 'Motivo / origen', ocultarEnMovil: true },
]);

function valorFecha(evento: Event): string {
    return (evento.target as HTMLInputElement).value;
}
</script>

<template>
    <Head title="Movimientos de inventario" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Movimientos de inventario"
            descripcion="Bitácora inmutable de entradas, salidas, ajustes y transferencias. Las correcciones se hacen con un movimiento compensatorio."
        >
            <template #acciones>
                <Button
                    v-if="permisos.transferir"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link :href="transferenciaCreate(consultaArticulo)">
                        <ArrowLeftRight />
                        Transferencia
                    </Link>
                </Button>
                <Button v-if="permisos.ajustar" as-child size="sm">
                    <Link :href="ajusteCreate(consultaArticulo)">
                        <SlidersHorizontal />
                        Registrar ajuste
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar artículo por nombre o SKU"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.tipo"
                    :opciones="tipos"
                    etiqueta="Filtrar por tipo de movimiento"
                    texto-todos="Todos los tipos"
                    @update:model-value="(tipo) => aplicar({ tipo })"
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
                        aria-label="Desde (fecha)"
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
                        aria-label="Hasta (fecha)"
                        @change="
                            (e: Event) => aplicar({ hasta: valorFecha(e) })
                        "
                    />
                </label>
                <Button
                    v-if="articuloFiltrado"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="h-8"
                    :aria-label="`Quitar filtro de artículo ${articuloFiltrado.nombre}`"
                    @click="aplicar({ articulo: undefined })"
                >
                    {{ articuloFiltrado.nombre }}
                    <X />
                </Button>
            </template>
        </BarraFiltros>

        <p class="px-4 pb-2 text-xs text-muted-foreground md:px-6">
            Fechas en hora del centro de México.
        </p>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="movimientos.data"
                etiqueta="Movimientos de inventario"
            >
                <template #celda-fecha="{ fila }">
                    <span class="whitespace-nowrap">{{ fila.fecha }}</span>
                </template>
                <template #celda-articulo="{ fila }">
                    <div class="min-w-0">
                        <Link
                            v-if="fila.material_id"
                            :href="materialShow(fila.material_id)"
                            class="text-foreground hover:underline"
                            >{{ fila.articulo }}</Link
                        >
                        <span v-else>{{ fila.articulo }}</span>
                        <span
                            v-if="fila.sku"
                            class="block font-mono text-xs text-muted-foreground"
                            >{{ fila.sku }}</span
                        >
                    </div>
                </template>
                <template #celda-cantidad="{ fila }">
                    <span
                        :class="
                            esNegativo(fila.cantidad)
                                ? 'text-danger-foreground'
                                : 'text-success-foreground'
                        "
                        >{{ esNegativo(fila.cantidad) ? '' : '+'
                        }}{{ formatearCantidad(fila.cantidad) }}</span
                    >
                    <span class="ml-1 text-xs text-muted-foreground">{{
                        fila.unidad
                    }}</span>
                </template>
                <template #celda-saldo="{ fila }">
                    {{ formatearCantidad(fila.saldo) }}
                </template>
                <template #celda-costo_unitario="{ fila }">
                    {{ formatearCostoUnitario(fila.costo_unitario) }}
                </template>
                <template #celda-costo_total_centavos="{ fila }">
                    {{ formatearCentavos(fila.costo_total_centavos) }}
                </template>
                <template #celda-motivo="{ fila }">
                    <Link
                        v-if="fila.recepcion"
                        :href="recepcionShow(fila.recepcion.id)"
                        class="font-mono text-xs hover:underline"
                        >{{ fila.recepcion.folio }}</Link
                    >
                    <span
                        v-else
                        class="block max-w-xs truncate"
                        :title="fila.motivo ?? undefined"
                        >{{ fila.motivo ?? '—' }}</span
                    >
                    <span
                        v-if="fila.usuario"
                        class="block text-xs text-muted-foreground"
                        >{{ fila.usuario }}</span
                    >
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="History"
                        :titulo="
                            hayFiltros
                                ? 'Ningún movimiento coincide con los filtros'
                                : 'Aún no hay movimientos'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Prueba con otras fechas o limpia los filtros.'
                                : 'Registra un inventario inicial o recibe una compra.'
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="movimientos" />
        </div>
    </div>
</template>
