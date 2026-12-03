<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import DataTable from '@/components/admin/DataTable.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import {
    formatearCantidad,
    formatearCentavos,
    formatearCostoUnitario,
} from '@/components/inventario/formato';
import {
    index as ordenesIndex,
    show as ordenShow,
} from '@/routes/admin/compras/ordenes';
import { show } from '@/routes/admin/compras/recepciones';
import { show as materialShow } from '@/routes/admin/inventario/materiales';
import type { BreadcrumbItem, ColumnaTabla } from '@/types';

type LineaRecepcion = {
    id: number;
    descripcion: string;
    material_id: number | null;
    sku: string | null;
    unidad: string | null;
    cantidad: string;
    costo_unitario: string;
    costo_orden: string | null;
    importe_centavos: number;
};

defineProps<{
    recepcion: {
        id: number;
        folio: string;
        fecha: string;
        almacen: string;
        receptor: string | null;
        notas: string | null;
        registrada: string | null;
        orden_id: number;
        orden_folio: string;
        proveedor: string;
        importe_centavos: number;
    };
    lineas: LineaRecepcion[];
    puedeVerOrden: boolean;
}>();

defineOptions({
    layout: (paginaProps: {
        recepcion: {
            id: number;
            folio: string;
            orden_id: number;
            orden_folio: string;
        };
    }) => ({
        breadcrumbs: [
            { title: 'Órdenes de compra', href: ordenesIndex() },
            {
                title: paginaProps.recepcion.orden_folio,
                href: ordenShow(paginaProps.recepcion.orden_id),
            },
            {
                title: paginaProps.recepcion.folio,
                href: show(paginaProps.recepcion.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

const columnas: ColumnaTabla[] = [
    { clave: 'descripcion', titulo: 'Artículo' },
    { clave: 'cantidad', titulo: 'Cantidad', alineacion: 'derecha' },
    {
        clave: 'costo_orden',
        titulo: 'Costo en orden',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'costo_unitario', titulo: 'Costo real', alineacion: 'derecha' },
    { clave: 'importe_centavos', titulo: 'Importe', alineacion: 'derecha' },
];
</script>

<template>
    <Head :title="`Recepción ${recepcion.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="`Recepción ${recepcion.folio}`"
            :descripcion="`${recepcion.proveedor} · ${recepcion.almacen}`"
        />

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <section
                class="rounded-md border bg-surface"
                aria-labelledby="seccion-datos"
            >
                <h2
                    id="seccion-datos"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Datos de la recepción
                </h2>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-5"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">Orden</dt>
                        <dd>
                            <Link
                                v-if="puedeVerOrden"
                                :href="ordenShow(recepcion.orden_id)"
                                class="font-mono hover:underline"
                                >{{ recepcion.orden_folio }}</Link
                            >
                            <span v-else class="font-mono">{{
                                recepcion.orden_folio
                            }}</span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Fecha</dt>
                        <dd>{{ recepcion.fecha }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Recibió</dt>
                        <dd>{{ recepcion.receptor ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Registrada
                        </dt>
                        <dd>{{ recepcion.registrada ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Importe (sin impuestos)
                        </dt>
                        <dd class="font-medium" data-numerico>
                            {{ formatearCentavos(recepcion.importe_centavos) }}
                        </dd>
                    </div>
                    <div
                        v-if="recepcion.notas"
                        class="sm:col-span-3 lg:col-span-5"
                    >
                        <dt class="text-xs text-muted-foreground">Notas</dt>
                        <dd class="whitespace-pre-line">
                            {{ recepcion.notas }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section
                class="rounded-md border bg-surface"
                aria-labelledby="seccion-lineas"
            >
                <h2
                    id="seccion-lineas"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Artículos recibidos
                </h2>
                <DataTable
                    :columnas="columnas"
                    :filas="lineas"
                    etiqueta="Artículos recibidos"
                >
                    <template #celda-descripcion="{ fila }">
                        <Link
                            v-if="fila.material_id"
                            :href="materialShow(fila.material_id)"
                            class="hover:underline"
                            >{{ fila.descripcion }}</Link
                        >
                        <span v-else>{{ fila.descripcion }}</span>
                        <span
                            v-if="fila.sku"
                            class="block font-mono text-xs text-muted-foreground"
                            >{{ fila.sku }}</span
                        >
                    </template>
                    <template #celda-cantidad="{ fila }">
                        {{ formatearCantidad(fila.cantidad) }}
                        <span class="text-xs text-muted-foreground">{{
                            fila.unidad
                        }}</span>
                    </template>
                    <template #celda-costo_orden="{ fila }">
                        {{ formatearCostoUnitario(fila.costo_orden) }}
                    </template>
                    <template #celda-costo_unitario="{ fila }">
                        {{ formatearCostoUnitario(fila.costo_unitario) }}
                    </template>
                    <template #celda-importe_centavos="{ fila }">
                        {{ formatearCentavos(fila.importe_centavos) }}
                    </template>
                </DataTable>
            </section>
        </div>
    </div>
</template>
