<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Boxes, ShoppingCart } from '@lucide/vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import {
    claseSeccion,
    claseTituloSeccion,
} from '@/components/finanzas/estados';
import { show as pedidoShow } from '@/routes/admin/comercial/pedidos';
import { index } from '@/routes/admin/tienda/carritos';
import type { ColumnaTabla, Paginador } from '@/types';

type CarritoFila = {
    id: number;
    usuario: string;
    lineas: number;
    piezas: number;
    actividad: string | null;
};
type ReservaFila = {
    id: number;
    pedido_id: number;
    folio: string;
    articulo: string;
    almacen: string;
    cantidad: string;
    estado: string;
    estado_etiqueta: string;
    vence: string | null;
};

/** Consulta de solo lectura: carritos activos y existencias apartadas por pedidos de la tienda. */
defineProps<{
    carritos: Paginador<CarritoFila>;
    reservas: Paginador<ReservaFila>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Carritos y reservas', href: index() }] },
});

const columnasCarritos: ColumnaTabla[] = [
    { clave: 'id', titulo: 'Carrito' },
    { clave: 'usuario', titulo: 'Cliente' },
    { clave: 'lineas', titulo: 'Productos', alineacion: 'derecha' },
    { clave: 'piezas', titulo: 'Piezas', alineacion: 'derecha' },
    { clave: 'actividad', titulo: 'Última actividad', ocultarEnMovil: true },
];
const columnasReservas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Pedido' },
    { clave: 'articulo', titulo: 'Artículo' },
    { clave: 'almacen', titulo: 'Almacén', ocultarEnMovil: true },
    { clave: 'cantidad', titulo: 'Cantidad', alineacion: 'derecha' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'vence', titulo: 'Vence', ocultarEnMovil: true },
];
</script>

<template>
    <Head title="Carritos y reservas" />

    <div class="flex flex-1 flex-col gap-6">
        <PageHeader
            titulo="Carritos y reservas"
            descripcion="Solo lectura. Las reservas vencidas se liberan automáticamente cada minuto."
        />

        <section
            :class="[claseSeccion, 'mx-0 md:mx-6']"
            aria-labelledby="titulo-reservas"
        >
            <h2 id="titulo-reservas" :class="claseTituloSeccion">
                Reservas vigentes
            </h2>
            <DataTable
                :columnas="columnasReservas"
                :filas="reservas.data"
                etiqueta="Reservas de inventario"
            >
                <template #celda-folio="{ fila }">
                    <Link
                        :href="pedidoShow(fila.pedido_id)"
                        class="font-mono font-medium hover:underline"
                        >{{ fila.folio }}</Link
                    >
                </template>
                <template #celda-cantidad="{ fila }"
                    ><span data-numerico>{{ fila.cantidad }}</span></template
                >
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="
                            fila.estado === 'confirmada'
                                ? 'exito'
                                : 'advertencia'
                        "
                    />
                </template>
                <template #celda-vence="{ fila }">{{
                    fila.vence ?? 'Hasta surtir'
                }}</template>
                <template #vacio
                    ><EstadoVacio
                        :icono="Boxes"
                        titulo="No hay existencias apartadas"
                /></template>
            </DataTable>
            <Paginacion :paginador="reservas" />
        </section>

        <section
            :class="[claseSeccion, 'mx-0 md:mx-6']"
            aria-labelledby="titulo-carritos"
        >
            <h2 id="titulo-carritos" :class="claseTituloSeccion">
                Carritos activos
            </h2>
            <DataTable
                :columnas="columnasCarritos"
                :filas="carritos.data"
                etiqueta="Carritos activos"
            >
                <template #celda-id="{ fila }"
                    ><span class="font-mono">#{{ fila.id }}</span></template
                >
                <template #vacio
                    ><EstadoVacio
                        :icono="ShoppingCart"
                        titulo="No hay carritos activos"
                /></template>
            </DataTable>
            <Paginacion :paginador="carritos" />
        </section>
    </div>
</template>
