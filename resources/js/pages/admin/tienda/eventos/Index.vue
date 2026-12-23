<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Webhook } from '@lucide/vue';
import { ref } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { Button } from '@/components/ui/button';
import { index, reintentar } from '@/routes/admin/tienda/eventos';
import type {
    ColumnaTabla,
    OpcionSelector,
    Paginador,
    TonoSemantico,
} from '@/types';

type EventoFila = {
    id: number;
    pasarela: string;
    tipo: string;
    cargo: string | null;
    estado: string;
    estado_etiqueta: string;
    error: string | null;
    recibido: string | null;
    procesado: string | null;
};

/** Eventos de la pasarela (solo lectura; sin carga útil). Reintentar vuelve a consultar el cargo al API. */
defineProps<{
    eventos: Paginador<EventoFila>;
    filtros: { buscar: string; estado: string };
    estados: OpcionSelector[];
    puedeReintentar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Eventos de la pasarela', href: index() }],
    },
});

const columnas: ColumnaTabla[] = [
    { clave: 'recibido', titulo: 'Recibido' },
    { clave: 'tipo', titulo: 'Tipo' },
    { clave: 'cargo', titulo: 'Cargo', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Procesamiento' },
    { clave: 'error', titulo: 'Detalle', ocultarEnMovil: true },
    { clave: 'acciones', titulo: '', alineacion: 'derecha' },
];

const tonos: Record<string, TonoSemantico> = {
    procesado: 'exito',
    ignorado: 'neutro',
    error: 'peligro',
    pendiente: 'advertencia',
};
const porReintentar = ref<EventoFila | null>(null);
const procesando = ref(false);

function confirmarReintento(): void {
    if (!porReintentar.value) {
        return;
    }

    procesando.value = true;
    router.post(
        reintentar(porReintentar.value.id).url,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                procesando.value = false;
                porReintentar.value = null;
            },
        },
    );
}
</script>

<template>
    <Head title="Eventos de la pasarela" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Eventos de la pasarela"
            descripcion="Notificaciones recibidas por el webhook. El pago solo se aplica tras consultar el cargo a la pasarela."
        />

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por tipo o id del cargo"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.estado"
                    :opciones="estados"
                    etiqueta="Filtrar por procesamiento"
                    texto-todos="Todos"
                    @update:model-value="(estado) => aplicar({ estado })"
                />
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="eventos.data"
                etiqueta="Eventos de la pasarela"
            >
                <template #celda-tipo="{ fila }">
                    <span class="font-mono">{{ fila.tipo }}</span>
                    <span
                        v-if="fila.pasarela === 'simulador'"
                        class="ml-2 text-muted-foreground"
                        >(simulador)</span
                    >
                </template>
                <template #celda-cargo="{ fila }"
                    ><span class="font-mono">{{
                        fila.cargo ?? '—'
                    }}</span></template
                >
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonos[fila.estado] ?? 'neutro'"
                    />
                </template>
                <template #celda-error="{ fila }"
                    ><span class="text-muted-foreground">{{
                        fila.error ?? ''
                    }}</span></template
                >
                <template #celda-acciones="{ fila }">
                    <Button
                        v-if="puedeReintentar && fila.estado === 'error'"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="porReintentar = fila"
                        >Reintentar</Button
                    >
                </template>
                <template #vacio
                    ><EstadoVacio :icono="Webhook" titulo="Aún no hay eventos"
                /></template>
            </DataTable>
            <Paginacion :paginador="eventos" />
        </div>

        <DialogoConfirmacion
            :open="porReintentar !== null"
            titulo="Reintentar el evento"
            descripcion="Se volverá a consultar el cargo en la pasarela y, si está pagado y coincide, se aplicará el pago."
            texto-confirmar="Reintentar"
            :procesando="procesando"
            @update:open="
                (abierto: boolean) => {
                    if (!abierto) porReintentar = null;
                }
            "
            @confirmar="confirmarReintento"
        />
    </div>
</template>
