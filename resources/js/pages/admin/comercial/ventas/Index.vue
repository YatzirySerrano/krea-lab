<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Receipt } from '@lucide/vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { Input } from '@/components/ui/input';
import { index, show } from '@/routes/admin/comercial/ventas';
import type { ColumnaTabla, Paginador } from '@/types';

type VentaFila = {
    id: number;
    folio: string;
    fecha: string | null;
    cliente: string;
    pedido: string | null;
    canal: string;
    subtotal_centavos: number;
    total_centavos: number;
    notas_credito: number;
};

defineProps<{
    ventas: Paginador<VentaFila>;
    filtros: { buscar: string; desde: string; hasta: string };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Ventas', href: index() }] },
});

const columnas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'fecha', titulo: 'Reconocida' },
    { clave: 'cliente', titulo: 'Cliente' },
    { clave: 'pedido', titulo: 'Pedido', ocultarEnMovil: true },
    { clave: 'canal', titulo: 'Canal', ocultarEnMovil: true },
    {
        clave: 'notas_credito',
        titulo: 'Notas',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'subtotal_centavos',
        titulo: 'Subtotal',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'total_centavos', titulo: 'Total', alineacion: 'derecha' },
];

function valorFecha(evento: Event): string {
    return (evento.target as HTMLInputElement).value;
}
</script>

<template>
    <Head title="Ventas" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Ventas"
            descripcion="Ventas reconocidas al entregar o en mostrador. Una venta no se edita: se corrige con nota de crédito."
        />

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por folio o cliente"
        >
            <template #default="{ aplicar }">
                <label
                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                >
                    Desde
                    <Input
                        type="date"
                        :model-value="filtros.desde"
                        class="h-8 w-36 md:text-compacto"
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
                :filas="ventas.data"
                etiqueta="Ventas"
            >
                <template #celda-folio="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="font-mono font-medium hover:underline"
                        >{{ fila.folio }}</Link
                    >
                </template>
                <template #celda-pedido="{ fila }">{{
                    fila.pedido ?? '—'
                }}</template>
                <template #celda-subtotal_centavos="{ fila }">{{
                    formatearCentavos(fila.subtotal_centavos)
                }}</template>
                <template #celda-total_centavos="{ fila }">{{
                    formatearCentavos(fila.total_centavos)
                }}</template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Receipt"
                        titulo="Sin ventas en el rango"
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="ventas" />
        </div>
    </div>
</template>
