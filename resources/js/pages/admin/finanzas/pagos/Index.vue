<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Banknote } from '@lucide/vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { tonoEstado } from '@/components/finanzas/estados';
import { index, show } from '@/routes/admin/finanzas/pagos';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { PagoFila } from '@/types/finanzas';

defineProps<{
    pagos: Paginador<PagoFila>;
    filtros: { buscar: string; tipo: string; cuenta: string; estado: string };
    tipos: OpcionSelector[];
    estados: OpcionSelector[];
    cuentas: OpcionSelector[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Pagos', href: index() }] },
});

const columnas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'tipo_etiqueta', titulo: 'Tipo' },
    { clave: 'metodo_etiqueta', titulo: 'Método', ocultarEnMovil: true },
    { clave: 'cuenta', titulo: 'Cuenta', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    {
        clave: 'saldo_no_aplicado_centavos',
        titulo: 'Sin aplicar',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'monto_centavos', titulo: 'Monto', alineacion: 'derecha' },
];
</script>

<template>
    <Head title="Pagos" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Pagos"
            descripcion="Entradas y salidas de dinero. Un pago no se edita ni se borra: se cancela con un movimiento de reversa."
        />

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por folio o referencia"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.tipo"
                    :opciones="tipos"
                    etiqueta="Filtrar por tipo"
                    texto-todos="Todos los tipos"
                    @update:model-value="(tipo) => aplicar({ tipo })"
                />
                <SelectorFiltro
                    :model-value="filtros.cuenta"
                    :opciones="cuentas"
                    etiqueta="Filtrar por cuenta"
                    texto-todos="Todas las cuentas"
                    @update:model-value="(cuenta) => aplicar({ cuenta })"
                />
                <SelectorFiltro
                    :model-value="filtros.estado"
                    :opciones="estados"
                    etiqueta="Filtrar por estado"
                    texto-todos="Todos los estados"
                    @update:model-value="(estado) => aplicar({ estado })"
                />
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="pagos.data"
                etiqueta="Pagos"
            >
                <template #celda-folio="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="font-mono font-medium hover:underline"
                        >{{ fila.folio }}</Link
                    >
                    <span
                        v-if="fila.es_reversa"
                        class="ml-1 text-xs text-muted-foreground"
                        >reversa</span
                    >
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonoEstado(fila.estado)"
                    />
                </template>
                <template #celda-saldo_no_aplicado_centavos="{ fila }">{{
                    formatearCentavos(fila.saldo_no_aplicado_centavos)
                }}</template>
                <template #celda-monto_centavos="{ fila }">
                    <span data-numerico
                        >{{ fila.direccion === 'salida' ? '−' : ''
                        }}{{ formatearCentavos(fila.monto_centavos) }}</span
                    >
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Banknote"
                        titulo="Sin pagos registrados"
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="pagos" />
        </div>
    </div>
</template>
