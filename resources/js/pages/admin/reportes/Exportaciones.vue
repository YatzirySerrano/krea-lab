<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { FileDown } from '@lucide/vue';
import DataTable from '@/components/admin/DataTable.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { index } from '@/routes/admin/reportes';
import { index as exportacionesIndex } from '@/routes/admin/reportes/exportaciones';
import type { ColumnaTabla, TonoSemantico } from '@/types';

type Exportacion = {
    uuid: string;
    titulo: string;
    formato: string;
    estado: 'pendiente' | 'lista' | 'fallida';
    filas: number | null;
    solicitada: string | null;
    expira: string | null;
    descarga: string | null;
};

defineProps<{
    exportaciones: Exportacion[];
    vigenciaHoras: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Reportes', href: index() },
            { title: 'Exportaciones', href: exportacionesIndex() },
        ],
    },
});

const columnas: ColumnaTabla[] = [
    { clave: 'titulo', titulo: 'Reporte' },
    { clave: 'formato', titulo: 'Formato', ancho: '6rem' },
    { clave: 'estado', titulo: 'Estado', ancho: '9rem' },
    { clave: 'filas', titulo: 'Filas', alineacion: 'derecha', ancho: '6rem' },
    { clave: 'solicitada', titulo: 'Solicitada', ocultarEnMovil: true },
    { clave: 'expira', titulo: 'Vence', ocultarEnMovil: true },
    { clave: 'descarga', titulo: '', alineacion: 'derecha', ancho: '8rem' },
];

const estados: Record<
    Exportacion['estado'],
    { etiqueta: string; tono: TonoSemantico }
> = {
    pendiente: { etiqueta: 'Generando', tono: 'info' },
    lista: { etiqueta: 'Lista', tono: 'exito' },
    fallida: { etiqueta: 'No se generó', tono: 'peligro' },
};
</script>

<template>
    <Head title="Exportaciones" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Exportaciones"
            :descripcion="`Exportaciones grandes generadas en segundo plano. Los archivos se conservan ${vigenciaHoras} horas y solo tú puedes descargarlos.`"
        />

        <div class="px-4 py-6 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="exportaciones"
                :clave-fila="(fila) => fila.uuid"
                etiqueta="Exportaciones"
                titulo-vacio="No tienes exportaciones vigentes"
                descripcion-vacia="Las exportaciones de más filas que el límite inmediato aparecen aquí cuando las solicitas desde un reporte."
            >
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :tono="estados[fila.estado].tono"
                        :etiqueta="estados[fila.estado].etiqueta"
                    />
                </template>
                <template #celda-descarga="{ fila }">
                    <a
                        v-if="fila.descarga"
                        :href="fila.descarga"
                        class="inline-flex items-center gap-1 text-compacto font-medium hover:underline"
                    >
                        <FileDown class="size-4" />
                        Descargar
                    </a>
                </template>
            </DataTable>
        </div>
    </div>
</template>
