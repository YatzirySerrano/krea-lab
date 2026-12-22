<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Cog, Plus } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import {
    formatearHoras,
    tonoEstadoMaquina,
} from '@/components/maquinaria/presentacion';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/admin/maquinaria/maquinas';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { MaquinaFila } from '@/types/maquinaria';

const props = defineProps<{
    maquinas: Paginador<MaquinaFila>;
    filtros: { buscar: string; estado: string; tipo: string };
    opciones: { estados: OpcionSelector[]; tipos: OpcionSelector[] };
    puedeAdministrar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Máquinas', href: index() }],
    },
});

const hayFiltros = computed(
    () =>
        props.filtros.buscar !== '' ||
        props.filtros.estado !== '' ||
        props.filtros.tipo !== '',
);

const columnas: ColumnaTabla[] = [
    { clave: 'codigo', titulo: 'Máquina' },
    { clave: 'tipo', titulo: 'Tipo', ocultarEnMovil: true },
    { clave: 'marca_modelo', titulo: 'Marca y modelo', ocultarEnMovil: true },
    { clave: 'horometro_horas', titulo: 'Horómetro', alineacion: 'derecha' },
    { clave: 'responsable', titulo: 'Responsable', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
];
</script>

<template>
    <Head title="Máquinas" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Máquinas"
            descripcion="Equipo del taller, su estado operativo, horómetro y alertas de mantenimiento."
        >
            <template v-if="puedeAdministrar" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Nueva máquina
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por código, nombre, marca, modelo o serie"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.estado"
                    :opciones="opciones.estados"
                    etiqueta="Filtrar por estado"
                    texto-todos="Todos los estados"
                    @update:model-value="(estado) => aplicar({ estado })"
                />
                <SelectorFiltro
                    :model-value="filtros.tipo"
                    :opciones="opciones.tipos"
                    etiqueta="Filtrar por tipo"
                    texto-todos="Todos los tipos"
                    @update:model-value="(tipo) => aplicar({ tipo })"
                />
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="maquinas.data"
                etiqueta="Listado de máquinas"
            >
                <template #celda-codigo="{ fila }">
                    <div class="min-w-0">
                        <Link
                            :href="show(fila.id)"
                            class="font-medium text-foreground hover:underline"
                            >{{ fila.nombre }}</Link
                        >
                        <span
                            class="block font-mono text-xs text-muted-foreground"
                            >{{ fila.codigo }}</span
                        >
                    </div>
                </template>
                <template #celda-horometro_horas="{ fila }">
                    <span class="tabular-nums">{{
                        formatearHoras(fila.horometro_horas)
                    }}</span>
                </template>
                <template #celda-estado="{ fila }">
                    <div class="flex flex-col gap-0.5">
                        <IndicadorEstado
                            :etiqueta="fila.estado_etiqueta"
                            :tono="tonoEstadoMaquina(fila.estado)"
                        />
                        <span
                            v-if="fila.alertas_abiertas > 0"
                            class="text-xs text-warning-foreground"
                            >{{
                                fila.alertas_abiertas === 1
                                    ? '1 alerta de mantenimiento'
                                    : `${fila.alertas_abiertas} alertas de mantenimiento`
                            }}</span
                        >
                    </div>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Cog"
                        :titulo="
                            hayFiltros
                                ? 'Ninguna máquina coincide con los filtros'
                                : 'Aún no hay máquinas registradas'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Prueba con otra búsqueda o limpia los filtros.'
                                : undefined
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="maquinas" />
        </div>
    </div>
</template>
