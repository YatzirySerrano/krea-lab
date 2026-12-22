<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed } from 'vue';
import DataTable from '@/components/admin/DataTable.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import {
    claseSeccion,
    claseTituloSeccion,
    tonoEstado,
} from '@/components/finanzas/estados';
import { Button } from '@/components/ui/button';
import { index, show } from '@/routes/admin/finanzas/documentos';
import { create as crearGasto } from '@/routes/admin/finanzas/gastos';
import type { ColumnaTabla, OpcionSelector } from '@/types';
import type { Antiguedad, DocumentoFila } from '@/types/finanzas';

type DocumentoAbierto = {
    id: number;
    folio: string;
    concepto: string;
    contraparte: string | null;
    fecha_documento: string;
    fecha_vencimiento: string | null;
    dias_vencido: number;
    grupo: string;
    total_centavos: number;
    saldo_centavos: number;
};

const props = defineProps<{
    naturaleza: string;
    naturalezas: OpcionSelector[];
    antiguedad: Antiguedad & { documentos: DocumentoAbierto[] };
    recientes: DocumentoFila[];
    puedeRegistrarGasto: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Cuentas por cobrar y por pagar', href: index() },
        ],
    },
});

const tramos: { clave: keyof Antiguedad; titulo: string }[] = [
    { clave: 'corriente', titulo: 'Al corriente' },
    { clave: 'd1_30', titulo: '1–30 días' },
    { clave: 'd31_60', titulo: '31–60 días' },
    { clave: 'd61_90', titulo: '61–90 días' },
    { clave: 'mas_90', titulo: 'Más de 90' },
    { clave: 'total', titulo: 'Total abierto' },
];

const titulo = computed(
    () =>
        props.naturalezas.find((n) => n.valor === props.naturaleza)?.etiqueta ??
        'Documentos',
);

const columnasAbiertos: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Documento' },
    { clave: 'contraparte', titulo: 'Contraparte', ocultarEnMovil: true },
    { clave: 'fecha_documento', titulo: 'Fecha' },
    { clave: 'fecha_vencimiento', titulo: 'Vence', ocultarEnMovil: true },
    { clave: 'dias_vencido', titulo: 'Días vencido', alineacion: 'derecha' },
    { clave: 'saldo_centavos', titulo: 'Saldo', alineacion: 'derecha' },
];

const columnasRecientes: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Documento' },
    { clave: 'categoria', titulo: 'Categoría', ocultarEnMovil: true },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'total_centavos', titulo: 'Total', alineacion: 'derecha' },
    { clave: 'saldo_centavos', titulo: 'Saldo', alineacion: 'derecha' },
];
</script>

<template>
    <Head :title="titulo" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="titulo"
            descripcion="Saldos abiertos por antigüedad (días desde el vencimiento o, si no hay, desde la fecha del documento)."
        >
            <template v-if="puedeRegistrarGasto" #acciones>
                <Button as-child size="sm">
                    <Link :href="crearGasto()"><Plus />Registrar gasto</Link>
                </Button>
            </template>
        </PageHeader>

        <nav class="flex gap-1 border-b px-4 md:px-6" aria-label="Naturaleza">
            <Link
                v-for="opcion in naturalezas"
                :key="opcion.valor"
                :href="index({ query: { naturaleza: opcion.valor } })"
                class="border-b-2 px-3 py-2 text-compacto"
                :class="
                    opcion.valor === naturaleza
                        ? 'border-foreground font-medium'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                :aria-current="opcion.valor === naturaleza ? 'page' : undefined"
            >
                {{ opcion.etiqueta }}
            </Link>
        </nav>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <dl
                class="grid grid-cols-2 gap-x-6 gap-y-3 text-compacto sm:grid-cols-3 lg:grid-cols-6"
            >
                <div v-for="tramo in tramos" :key="tramo.clave">
                    <dt class="text-xs text-muted-foreground">
                        {{ tramo.titulo }}
                    </dt>
                    <dd
                        data-numerico
                        :class="tramo.clave === 'total' ? 'font-medium' : ''"
                    >
                        {{ formatearCentavos(antiguedad[tramo.clave]) }}
                    </dd>
                </div>
            </dl>

            <section :class="claseSeccion" aria-labelledby="seccion-abiertos">
                <h2 id="seccion-abiertos" :class="claseTituloSeccion">
                    Saldos abiertos
                </h2>
                <DataTable
                    :columnas="columnasAbiertos"
                    :filas="antiguedad.documentos"
                    etiqueta="Saldos abiertos"
                    titulo-vacio="Sin saldos abiertos"
                >
                    <template #celda-folio="{ fila }">
                        <Link
                            :href="show(fila.id)"
                            class="font-mono hover:underline"
                            >{{ fila.folio }}</Link
                        >
                        <span class="block text-xs text-muted-foreground">{{
                            fila.concepto
                        }}</span>
                    </template>
                    <template #celda-contraparte="{ fila }">{{
                        fila.contraparte ?? '—'
                    }}</template>
                    <template #celda-fecha_vencimiento="{ fila }">{{
                        fila.fecha_vencimiento ?? '—'
                    }}</template>
                    <template #celda-dias_vencido="{ fila }">
                        <span
                            :class="
                                fila.dias_vencido > 30
                                    ? 'font-medium text-danger-foreground'
                                    : ''
                            "
                            >{{ fila.dias_vencido }}</span
                        >
                    </template>
                    <template #celda-saldo_centavos="{ fila }">{{
                        formatearCentavos(fila.saldo_centavos)
                    }}</template>
                </DataTable>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-recientes">
                <h2 id="seccion-recientes" :class="claseTituloSeccion">
                    Documentos recientes
                </h2>
                <DataTable
                    :columnas="columnasRecientes"
                    :filas="recientes"
                    etiqueta="Documentos recientes"
                    titulo-vacio="Sin documentos"
                >
                    <template #celda-folio="{ fila }">
                        <Link
                            :href="show(fila.id)"
                            class="font-mono hover:underline"
                            >{{ fila.folio }}</Link
                        >
                        <span class="block text-xs text-muted-foreground"
                            >{{ fila.concepto
                            }}{{
                                fila.contraparte ? ` · ${fila.contraparte}` : ''
                            }}</span
                        >
                    </template>
                    <template #celda-estado="{ fila }">
                        <IndicadorEstado
                            :etiqueta="fila.estado_etiqueta"
                            :tono="tonoEstado(fila.estado)"
                        />
                    </template>
                    <template #celda-total_centavos="{ fila }">{{
                        formatearCentavos(fila.total_centavos)
                    }}</template>
                    <template #celda-saldo_centavos="{ fila }">{{
                        formatearCentavos(fila.saldo_centavos)
                    }}</template>
                </DataTable>
            </section>
        </div>
    </div>
</template>
