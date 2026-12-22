<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import DataTable from '@/components/admin/DataTable.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { tonoEstado } from '@/components/finanzas/estados';
import { index, show } from '@/routes/admin/finanzas/periodos';
import type { ColumnaTabla } from '@/types';

type PeriodoFila = {
    id: number;
    nombre: string;
    estado: string;
    estado_etiqueta: string;
    cerrado_en: string | null;
    cerrado_por: string | null;
    puede_cerrar: boolean;
    puede_reabrir: boolean;
};

defineProps<{ periodos: PeriodoFila[] }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Periodos', href: index() }] },
});

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Periodo' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'cerrado_en', titulo: 'Cerrado', ocultarEnMovil: true },
    { clave: 'cerrado_por', titulo: 'Cerró', ocultarEnMovil: true },
];
</script>

<template>
    <Head title="Periodos" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Periodos financieros"
            descripcion="Un mes comercial cerrado no admite registros nuevos; las correcciones se hacen en el periodo abierto. Reabrir exige motivo y queda auditado."
        />
        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="periodos"
                etiqueta="Periodos"
                titulo-vacio="Sin periodos"
            >
                <template #celda-nombre="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="font-medium hover:underline"
                        >{{ fila.nombre }}</Link
                    >
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonoEstado(fila.estado)"
                    />
                </template>
                <template #celda-cerrado_en="{ fila }">{{
                    fila.cerrado_en ?? '—'
                }}</template>
                <template #celda-cerrado_por="{ fila }">{{
                    fila.cerrado_por ?? '—'
                }}</template>
            </DataTable>
        </div>
    </div>
</template>
