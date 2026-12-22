<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ClipboardX, Plus } from '@lucide/vue';
import { ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import { claseSelect } from '@/components/personal/formato';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { destroy, store } from '@/routes/admin/personal/empleados/incidencias';
import type { ColumnaTabla, OpcionSelector } from '@/types';
import type { IncidenciaEmpleado } from '@/types/personal';

const props = defineProps<{
    empleadoId: number;
    incidencias: IncidenciaEmpleado[];
    tiposIncidencia: OpcionSelector[];
}>();

const columnas: ColumnaTabla[] = [
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'tipo', titulo: 'Tipo' },
    { clave: 'descripcion', titulo: 'Descripción', ocultarEnMovil: true },
    { clave: 'registrada_por', titulo: 'Registró', ocultarEnMovil: true },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

const formulario = useForm({
    tipo_incidencia_id: '',
    fecha: '',
    descripcion: '',
});
const dialogo = ref(false);

function abrir(): void {
    formulario.reset();
    formulario.clearErrors();
    dialogo.value = true;
}

function guardar(): void {
    formulario.submit(store(props.empleadoId), {
        preserveScroll: true,
        onSuccess: () => {
            dialogo.value = false;
        },
    });
}

const porEliminar = ref<IncidenciaEmpleado | null>(null);
const dialogoEliminar = ref(false);
const eliminando = ref(false);

function eliminar(): void {
    if (porEliminar.value === null) {
        return;
    }

    router.visit(
        destroy({
            empleado: props.empleadoId,
            incidencia: porEliminar.value.id,
        }),
        {
            preserveScroll: true,
            onStart: () => {
                eliminando.value = true;
            },
            onFinish: () => {
                eliminando.value = false;
                dialogoEliminar.value = false;
            },
        },
    );
}
</script>

<template>
    <section class="rounded-md border bg-surface" aria-labelledby="titulo-inc">
        <div
            class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
        >
            <h2 id="titulo-inc" class="text-compacto font-medium">
                Incidencias
            </h2>
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="h-7"
                :disabled="tiposIncidencia.length === 0"
                @click="abrir"
            >
                <Plus />
                Registrar incidencia
            </Button>
        </div>
        <Aviso
            v-if="tiposIncidencia.length === 0"
            tono="advertencia"
            class="m-4"
        >
            No hay tipos de incidencia activos. Agrégalos en Catálogos de
            personal.
        </Aviso>
        <DataTable
            :columnas="columnas"
            :filas="incidencias"
            etiqueta="Incidencias del empleado"
        >
            <template #celda-acciones="{ fila }">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-7 text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                    @click="
                        porEliminar = fila;
                        dialogoEliminar = true;
                    "
                    >Eliminar</Button
                >
            </template>
            <template #vacio>
                <EstadoVacio :icono="ClipboardX" titulo="Sin incidencias" />
            </template>
        </DataTable>

        <Dialog v-model:open="dialogo">
            <DialogContent class="gap-5 sm:max-w-md">
                <DialogHeader>
                    <DialogTitle class="text-base"
                        >Registrar incidencia</DialogTitle
                    >
                </DialogHeader>
                <form
                    id="formulario-incidencia"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Tipo"
                        :error="formulario.errors.tipo_incidencia_id"
                        requerido
                    >
                        <select
                            :id="id"
                            v-model="formulario.tipo_incidencia_id"
                            :class="claseSelect"
                        >
                            <option value="" disabled>Selecciona…</option>
                            <option
                                v-for="opcion in tiposIncidencia"
                                :key="opcion.valor"
                                :value="opcion.valor"
                            >
                                {{ opcion.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Fecha"
                        :error="formulario.errors.fecha"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Descripción"
                        :error="formulario.errors.descripcion"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.descripcion"
                            rows="3"
                            maxlength="2000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                </form>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="formulario.processing"
                        @click="dialogo = false"
                        >Cancelar</Button
                    >
                    <Button
                        type="submit"
                        form="formulario-incidencia"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        Registrar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <DialogoConfirmacion
            v-model:open="dialogoEliminar"
            titulo="¿Eliminar la incidencia?"
            descripcion="Úsalo solo para corregir capturas erróneas. La eliminación queda en la bitácora."
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </section>
</template>
