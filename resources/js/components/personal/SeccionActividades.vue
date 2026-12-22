<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ListChecks, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import {
    claseSelect,
    fechaLegible,
    tonoEstadoActividad,
} from '@/components/personal/formato';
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
import { store, update } from '@/routes/admin/personal/empleados/actividades';
import type { ColumnaTabla, OpcionSelector } from '@/types';
import type { ActividadEmpleado, EstadoActividad } from '@/types/personal';

const props = defineProps<{
    empleadoId: number;
    actividades: ActividadEmpleado[];
    puedeGestionar: boolean;
    estados: OpcionSelector[];
}>();

const columnas = computed<ColumnaTabla[]>(() => [
    { clave: 'titulo', titulo: 'Actividad' },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'fecha_limite', titulo: 'Límite', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    ...(props.puedeGestionar
        ? [
              {
                  clave: 'acciones',
                  titulo: '',
                  alineacion: 'derecha' as const,
                  ancho: '1%',
              },
          ]
        : []),
]);

const formulario = useForm({
    titulo: '',
    descripcion: '',
    estado: 'pendiente' as EstadoActividad,
    fecha: '',
    fecha_limite: '',
});
const editando = ref<ActividadEmpleado | null>(null);
const dialogo = ref(false);

function abrir(actividad: ActividadEmpleado | null): void {
    editando.value = actividad;
    formulario.defaults({
        titulo: actividad?.titulo ?? '',
        descripcion: actividad?.descripcion ?? '',
        estado: actividad?.estado ?? 'pendiente',
        fecha: actividad?.fecha ?? '',
        fecha_limite: actividad?.fecha_limite ?? '',
    });
    formulario.reset();
    formulario.clearErrors();
    dialogo.value = true;
}

function guardar(): void {
    const destino = editando.value
        ? update({ empleado: props.empleadoId, actividad: editando.value.id })
        : store(props.empleadoId);

    formulario.submit(destino, {
        preserveScroll: true,
        onSuccess: () => {
            dialogo.value = false;
        },
    });
}
</script>

<template>
    <section class="rounded-md border bg-surface" aria-labelledby="titulo-act">
        <div
            class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
        >
            <h2 id="titulo-act" class="text-compacto font-medium">
                Actividades asignadas
            </h2>
            <Button
                v-if="puedeGestionar"
                type="button"
                variant="outline"
                size="sm"
                class="h-7"
                @click="abrir(null)"
            >
                <Plus />
                Asignar actividad
            </Button>
        </div>
        <DataTable
            :columnas="columnas"
            :filas="actividades"
            etiqueta="Actividades del empleado"
        >
            <template #celda-titulo="{ fila }">
                <span class="font-medium">{{ fila.titulo }}</span>
                <span
                    v-if="fila.descripcion"
                    class="block text-xs whitespace-pre-line text-muted-foreground"
                    >{{ fila.descripcion }}</span
                >
            </template>
            <template #celda-fecha="{ fila }">
                {{ fechaLegible(fila.fecha) }}
            </template>
            <template #celda-fecha_limite="{ fila }">
                {{ fechaLegible(fila.fecha_limite) }}
            </template>
            <template #celda-estado="{ fila }">
                <IndicadorEstado
                    :etiqueta="fila.estado_etiqueta"
                    :tono="tonoEstadoActividad(fila.estado)"
                />
                <span
                    v-if="fila.completada_en"
                    class="block text-xs text-muted-foreground"
                    >{{ fila.completada_en }}</span
                >
            </template>
            <template #celda-acciones="{ fila }">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-7"
                    @click="abrir(fila)"
                    >Editar</Button
                >
            </template>
            <template #vacio>
                <EstadoVacio
                    :icono="ListChecks"
                    titulo="Sin actividades asignadas"
                />
            </template>
        </DataTable>

        <Dialog v-model:open="dialogo">
            <DialogContent class="gap-5 sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle class="text-base">{{
                        editando ? 'Editar actividad' : 'Asignar actividad'
                    }}</DialogTitle>
                </DialogHeader>
                <form
                    id="formulario-actividad"
                    class="grid gap-4 sm:grid-cols-3"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Título"
                        :error="formulario.errors.titulo"
                        requerido
                        class="sm:col-span-3"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.titulo"
                            maxlength="160"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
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
                        etiqueta="Fecha límite"
                        :error="formulario.errors.fecha_limite"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha_limite"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Estado"
                        :error="formulario.errors.estado"
                        requerido
                    >
                        <select
                            :id="id"
                            v-model="formulario.estado"
                            :class="claseSelect"
                        >
                            <option
                                v-for="opcion in estados"
                                :key="opcion.valor"
                                :value="opcion.valor"
                            >
                                {{ opcion.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Descripción"
                        :error="formulario.errors.descripcion"
                        opcional
                        class="sm:col-span-3"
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
                        form="formulario-actividad"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        Guardar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </section>
</template>
