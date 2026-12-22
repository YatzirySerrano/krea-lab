<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { BellRing } from '@lucide/vue';
import { ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { tonoEstadoAlerta } from '@/components/maquinaria/presentacion';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { descartar, index } from '@/routes/admin/maquinaria/alertas';
import { show } from '@/routes/admin/maquinaria/maquinas';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { AlertaFila } from '@/types/maquinaria';

defineProps<{
    alertas: Paginador<AlertaFila>;
    filtros: { estado: string };
    opciones: { estados: OpcionSelector[] };
    puedeRegistrar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Alertas de mantenimiento', href: index() }],
    },
});

const columnas: ColumnaTabla[] = [
    { clave: 'maquina', titulo: 'Máquina' },
    { clave: 'mensaje', titulo: 'Alerta' },
    { clave: 'generada_en', titulo: 'Generada', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'acciones', titulo: '', alineacion: 'derecha' },
];

function filtrar(estado: string): void {
    router.get(
        index.url(),
        { estado },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const alertaADescartar = ref<AlertaFila | null>(null);
const confirmacionAbierta = ref(false);
const motivo = ref('');
const error = ref<string | undefined>();
const procesando = ref(false);

function pedirDescartar(alerta: AlertaFila): void {
    alertaADescartar.value = alerta;
    motivo.value = '';
    error.value = undefined;
    confirmacionAbierta.value = true;
}

function confirmar(): void {
    if (!alertaADescartar.value) {
        return;
    }

    router.post(
        descartar.url(alertaADescartar.value.id),
        { motivo: motivo.value },
        {
            preserveScroll: true,
            onStart: () => (procesando.value = true),
            onFinish: () => (procesando.value = false),
            onSuccess: () => (confirmacionAbierta.value = false),
            onError: (errores) =>
                (error.value = errores.motivo ?? Object.values(errores)[0]),
        },
    );
}
</script>

<template>
    <Head title="Alertas de mantenimiento" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Alertas de mantenimiento"
            descripcion="Se generan por horas de uso o por días según cada plan, al registrar uso y en la revisión diaria. Solo hay una alerta abierta por plan."
        />

        <div class="flex flex-wrap items-center gap-2 px-4 py-3 md:px-6">
            <SelectorFiltro
                :model-value="filtros.estado"
                :opciones="opciones.estados"
                etiqueta="Filtrar por estado"
                texto-todos="Abiertas"
                @update:model-value="filtrar"
            />
        </div>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="alertas.data"
                etiqueta="Alertas de mantenimiento"
            >
                <template #celda-maquina="{ fila }">
                    <Link
                        :href="show(fila.maquina_id)"
                        class="font-medium hover:underline"
                        >{{ fila.maquina }}</Link
                    >
                    <span class="block text-xs text-muted-foreground">{{
                        fila.plan
                    }}</span>
                </template>
                <template #celda-mensaje="{ fila }">
                    {{ fila.mensaje }}
                    <span
                        v-if="fila.atendida_en"
                        class="block text-xs text-muted-foreground"
                    >
                        Cerrada {{ fila.atendida_en
                        }}<template v-if="fila.atendida_por">
                            por {{ fila.atendida_por }}</template
                        >
                    </span>
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonoEstadoAlerta(fila.estado)"
                    />
                </template>
                <template #celda-acciones="{ fila }">
                    <div
                        v-if="puedeRegistrar && fila.estado === 'abierta'"
                        class="flex justify-end gap-1"
                    >
                        <Button
                            as-child
                            size="sm"
                            variant="outline"
                            class="h-7"
                        >
                            <Link :href="show(fila.maquina_id)">Programar</Link>
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            class="h-7"
                            @click="pedirDescartar(fila)"
                            >Descartar</Button
                        >
                    </div>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="BellRing"
                        titulo="Sin alertas"
                        descripcion="No hay alertas con este filtro."
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="alertas" />
        </div>

        <DialogoConfirmacion
            v-model:open="confirmacionAbierta"
            titulo="Descartar alerta"
            descripcion="La alerta se cierra sin registrar mantenimiento y el plan podrá generar una nueva. El motivo queda en la bitácora."
            texto-confirmar="Descartar"
            :procesando="procesando"
            @confirmar="confirmar"
        >
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Motivo"
                :error="error"
                requerido
            >
                <Textarea
                    :id="id"
                    v-model="motivo"
                    rows="2"
                    maxlength="500"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    class="md:text-compacto"
                />
            </CampoFormulario>
        </DialogoConfirmacion>
    </div>
</template>
