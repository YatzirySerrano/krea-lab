<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { CalendarDays } from '@lucide/vue';
import { computed, ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import { tonoEstadoAusencia } from '@/components/personal/formato';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { aprobar, cancelar, rechazar } from '@/routes/admin/personal/ausencias';
import { show as empleadoShow } from '@/routes/admin/personal/empleados';
import type { ColumnaTabla } from '@/types';
import type { SolicitudAusencia } from '@/types/personal';

const props = withDefaults(
    defineProps<{
        solicitudes: SolicitudAusencia[];
        mostrarEmpleado?: boolean;
        tituloVacio?: string;
        descripcionVacia?: string;
    }>(),
    {
        mostrarEmpleado: false,
        tituloVacio: 'Sin solicitudes de ausencia',
        descripcionVacia: undefined,
    },
);

const columnas = computed<ColumnaTabla[]>(() => [
    ...(props.mostrarEmpleado
        ? [{ clave: 'empleado', titulo: 'Empleado' }]
        : []),
    { clave: 'tipo_etiqueta', titulo: 'Tipo' },
    { clave: 'periodo', titulo: 'Periodo' },
    { clave: 'dias', titulo: 'Días', alineacion: 'derecha' },
    { clave: 'estado', titulo: 'Estado' },
    {
        clave: 'resolucion',
        titulo: 'Resolución',
        ocultarEnMovil: true,
    },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
]);

type Accion = 'aprobar' | 'rechazar' | 'cancelar';

const textos: Record<
    Accion,
    { titulo: string; boton: string; requerido: boolean }
> = {
    aprobar: {
        titulo: 'Aprobar solicitud',
        boton: 'Aprobar',
        requerido: false,
    },
    rechazar: {
        titulo: 'Rechazar solicitud',
        boton: 'Rechazar',
        requerido: true,
    },
    cancelar: {
        titulo: 'Cancelar solicitud',
        boton: 'Cancelar solicitud',
        requerido: false,
    },
};

const formulario = useForm({ comentario: '' });
const dialogo = ref(false);
const accion = ref<Accion>('aprobar');
const seleccionada = ref<SolicitudAusencia | null>(null);

function abrir(solicitud: SolicitudAusencia, nueva: Accion): void {
    seleccionada.value = solicitud;
    accion.value = nueva;
    formulario.reset();
    formulario.clearErrors();
    dialogo.value = true;
}

function confirmar(): void {
    if (seleccionada.value === null) {
        return;
    }

    const destino = { aprobar, rechazar, cancelar }[accion.value];

    formulario.submit(destino(seleccionada.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogo.value = false;
        },
    });
}
</script>

<template>
    <div>
        <DataTable
            :columnas="columnas"
            :filas="solicitudes"
            etiqueta="Solicitudes de ausencia"
        >
            <template #celda-empleado="{ fila }">
                <Link
                    v-if="fila.empleado"
                    :href="empleadoShow(fila.empleado.id)"
                    class="font-medium hover:underline"
                    >{{ fila.empleado.nombre }}</Link
                >
            </template>
            <template #celda-periodo="{ fila }">
                <span class="whitespace-nowrap"
                    >{{ fila.fecha_inicio }} – {{ fila.fecha_fin }}</span
                >
                <span
                    v-if="fila.motivo"
                    class="block text-xs text-muted-foreground"
                    >{{ fila.motivo }}</span
                >
            </template>
            <template #celda-estado="{ fila }">
                <IndicadorEstado
                    :etiqueta="fila.estado_etiqueta"
                    :tono="tonoEstadoAusencia(fila.estado)"
                />
            </template>
            <template #celda-resolucion="{ fila }">
                <template v-if="fila.aprobador">
                    <span class="block">{{ fila.aprobador }}</span>
                    <span class="block text-xs text-muted-foreground">{{
                        fila.resuelta_en
                    }}</span>
                    <span
                        v-if="fila.comentario_resolucion"
                        class="block text-xs text-muted-foreground"
                        >{{ fila.comentario_resolucion }}</span
                    >
                </template>
                <span v-else class="text-muted-foreground">—</span>
            </template>
            <template #celda-acciones="{ fila }">
                <div class="flex justify-end gap-1">
                    <Button
                        v-if="fila.acciones.aprobar"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-7"
                        @click="abrir(fila, 'aprobar')"
                        >Aprobar</Button
                    >
                    <Button
                        v-if="fila.acciones.rechazar"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-7"
                        @click="abrir(fila, 'rechazar')"
                        >Rechazar</Button
                    >
                    <Button
                        v-if="fila.acciones.cancelar"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-7 text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                        @click="abrir(fila, 'cancelar')"
                        >Cancelar</Button
                    >
                </div>
            </template>
            <template #vacio>
                <EstadoVacio
                    :icono="CalendarDays"
                    :titulo="tituloVacio"
                    :descripcion="descripcionVacia"
                />
            </template>
        </DataTable>

        <Dialog v-model:open="dialogo">
            <DialogContent class="gap-5 sm:max-w-md">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">{{
                        textos[accion].titulo
                    }}</DialogTitle>
                    <DialogDescription
                        v-if="seleccionada"
                        class="text-compacto"
                    >
                        {{ seleccionada.tipo_etiqueta }} del
                        {{ seleccionada.fecha_inicio }} al
                        {{ seleccionada.fecha_fin }} ({{ seleccionada.dias }}
                        días naturales).
                    </DialogDescription>
                </DialogHeader>
                <form
                    id="formulario-resolucion-ausencia"
                    novalidate
                    @submit.prevent="confirmar"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Comentario"
                        :error="
                            formulario.errors.comentario ??
                            (formulario.errors as Record<string, string>).estado
                        "
                        :requerido="textos[accion].requerido"
                        :opcional="!textos[accion].requerido"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.comentario"
                            rows="3"
                            maxlength="500"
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
                        >Volver</Button
                    >
                    <Button
                        type="submit"
                        form="formulario-resolucion-ausencia"
                        size="sm"
                        :variant="
                            accion === 'aprobar' ? 'default' : 'destructive'
                        "
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        {{ textos[accion].boton }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
