<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CalendarClock, ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import {
    claseEncabezadoSeccion,
    claseSeccion,
    tonoEstadoMantenimiento,
} from '@/components/maquinaria/presentacion';
import { Button } from '@/components/ui/button';
import { index as alertasIndex } from '@/routes/admin/maquinaria/alertas';
import { index } from '@/routes/admin/maquinaria/mantenimientos';
import { show } from '@/routes/admin/maquinaria/maquinas';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { EventoCalendario, MantenimientoFila } from '@/types/maquinaria';

const props = defineProps<{
    mantenimientos: Paginador<MantenimientoFila>;
    calendario: { mes: string; eventos: EventoCalendario[] };
    filtros: { buscar: string; estado: string; tipo: string; mes: string };
    opciones: { estados: OpcionSelector[]; tipos: OpcionSelector[] };
    alertasAbiertas: number;
    puedeRegistrar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Mantenimientos', href: index() }],
    },
});

const columnas: ColumnaTabla[] = [
    { clave: 'titulo', titulo: 'Mantenimiento' },
    { clave: 'maquina', titulo: 'Máquina' },
    { clave: 'programado_para', titulo: 'Programado', ocultarEnMovil: true },
    { clave: 'fin', titulo: 'Realizado', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
];

const hayFiltros = computed(
    () =>
        props.filtros.buscar !== '' ||
        props.filtros.estado !== '' ||
        props.filtros.tipo !== '',
);

const nombresDias = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

/** Celdas del mes (semanas de lunes a domingo); null para días fuera del mes. */
const semanas = computed(() => {
    const [anio, mes] = props.calendario.mes.split('-').map(Number);
    const primerDia = new Date(anio, mes - 1, 1);
    const diasEnMes = new Date(anio, mes, 0).getDate();
    const desfase = (primerDia.getDay() + 6) % 7;
    const celdas: ({
        dia: number;
        fecha: string;
        eventos: EventoCalendario[];
    } | null)[] = [];

    for (let i = 0; i < desfase; i++) {
        celdas.push(null);
    }

    for (let dia = 1; dia <= diasEnMes; dia++) {
        const fecha = `${props.calendario.mes}-${String(dia).padStart(2, '0')}`;
        celdas.push({
            dia,
            fecha,
            eventos: props.calendario.eventos.filter((e) => e.fecha === fecha),
        });
    }

    while (celdas.length % 7 !== 0) {
        celdas.push(null);
    }

    const resultado = [];

    for (let i = 0; i < celdas.length; i += 7) {
        resultado.push(celdas.slice(i, i + 7));
    }

    return resultado;
});

const tituloMes = computed(() => {
    const [anio, mes] = props.calendario.mes.split('-').map(Number);

    return new Intl.DateTimeFormat('es-MX', {
        month: 'long',
        year: 'numeric',
    }).format(new Date(anio, mes - 1, 1));
});

function cambiarMes(delta: number): void {
    const [anio, mes] = props.calendario.mes.split('-').map(Number);
    const destino = new Date(anio, mes - 1 + delta, 1);
    const valor = `${destino.getFullYear()}-${String(destino.getMonth() + 1).padStart(2, '0')}`;

    router.get(
        index.url(),
        { ...props.filtros, mes: valor },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const clasesEvento: Record<string, string> = {
    programado: 'border-l-info',
    en_proceso: 'border-l-warning',
    completado: 'border-l-success',
};
</script>

<template>
    <Head title="Mantenimientos" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Mantenimientos"
            descripcion="Preventivos, correctivos e incidencias de todas las máquinas. Se programan y completan desde la ficha de cada máquina."
        />

        <div v-if="alertasAbiertas > 0" class="px-4 pt-4 md:px-6">
            <Aviso tono="advertencia">
                {{
                    alertasAbiertas === 1
                        ? 'Hay 1 alerta de mantenimiento abierta.'
                        : `Hay ${alertasAbiertas} alertas de mantenimiento abiertas.`
                }}
                <Link :href="alertasIndex()" class="font-medium underline"
                    >Ver alertas</Link
                >
            </Aviso>
        </div>

        <section
            :class="[claseSeccion, 'mx-4 mt-4 md:mx-6']"
            aria-labelledby="titulo-calendario"
        >
            <div :class="claseEncabezadoSeccion">
                <h2
                    id="titulo-calendario"
                    class="text-compacto font-medium capitalize"
                >
                    {{ tituloMes }}
                </h2>
                <div class="flex gap-1">
                    <Button
                        size="icon"
                        variant="ghost"
                        class="size-7"
                        aria-label="Mes anterior"
                        @click="cambiarMes(-1)"
                        ><ChevronLeft
                    /></Button>
                    <Button
                        size="icon"
                        variant="ghost"
                        class="size-7"
                        aria-label="Mes siguiente"
                        @click="cambiarMes(1)"
                        ><ChevronRight
                    /></Button>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[42rem] table-fixed text-xs">
                    <thead>
                        <tr class="border-b text-muted-foreground">
                            <th
                                v-for="nombre in nombresDias"
                                :key="nombre"
                                class="px-2 py-1.5 text-left font-medium"
                            >
                                {{ nombre }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(semana, s) in semanas"
                            :key="s"
                            class="border-b last:border-0"
                        >
                            <td
                                v-for="(celda, d) in semana"
                                :key="d"
                                class="h-20 border-r px-1.5 py-1 align-top last:border-r-0"
                                :class="{ 'bg-surface-sunken': celda === null }"
                            >
                                <template v-if="celda">
                                    <span
                                        class="text-muted-foreground tabular-nums"
                                        >{{ celda.dia }}</span
                                    >
                                    <ul class="mt-0.5 flex flex-col gap-0.5">
                                        <li
                                            v-for="evento in celda.eventos"
                                            :key="evento.id"
                                        >
                                            <Link
                                                :href="show(evento.maquina_id)"
                                                class="block truncate rounded-sm border-l-2 bg-muted px-1 py-0.5 hover:underline"
                                                :class="
                                                    clasesEvento[
                                                        evento.estado
                                                    ] ??
                                                    'border-l-muted-foreground'
                                                "
                                                :title="`${evento.maquina} · ${evento.titulo}`"
                                            >
                                                <span class="font-mono">{{
                                                    evento.maquina
                                                }}</span>
                                                {{ evento.titulo }}
                                            </Link>
                                        </li>
                                    </ul>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p
                v-if="calendario.eventos.length === 0"
                class="border-t px-4 py-2 text-xs text-muted-foreground"
            >
                Sin mantenimientos con fecha programada este mes.
            </p>
        </section>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por título, máquina o código"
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
                :filas="mantenimientos.data"
                etiqueta="Listado de mantenimientos"
            >
                <template #celda-titulo="{ fila }">
                    <span class="font-medium">{{ fila.titulo }}</span>
                    <span class="block text-xs text-muted-foreground">{{
                        fila.es_incidencia ? 'Incidencia' : fila.tipo_etiqueta
                    }}</span>
                </template>
                <template #celda-maquina="{ fila }">
                    <Link
                        :href="show(fila.maquina_id)"
                        class="hover:underline"
                        >{{ fila.maquina }}</Link
                    >
                </template>
                <template #celda-programado_para="{ fila }">{{
                    fila.programado_para ?? '—'
                }}</template>
                <template #celda-fin="{ fila }">{{ fila.fin ?? '—' }}</template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonoEstadoMantenimiento(fila.estado)"
                    />
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="CalendarClock"
                        :titulo="
                            hayFiltros
                                ? 'Ningún mantenimiento coincide con los filtros'
                                : 'Aún no hay mantenimientos'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Prueba con otra búsqueda o limpia los filtros.'
                                : 'Prográmalos desde la ficha de cada máquina.'
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="mantenimientos" />
        </div>
    </div>
</template>
