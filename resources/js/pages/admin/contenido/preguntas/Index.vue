<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { CircleHelp, Plus } from '@lucide/vue';
import { ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    destroy,
    index,
    store,
    update,
} from '@/routes/admin/contenido/preguntas';
import type { ColumnaTabla } from '@/types';
import type { PreguntaFila } from '@/types/contenidoAdmin';

defineProps<{
    preguntas: PreguntaFila[];
    categorias: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Preguntas frecuentes', href: index() }],
    },
});

const columnas: ColumnaTabla[] = [
    { clave: 'pregunta', titulo: 'Pregunta' },
    { clave: 'categoria', titulo: 'Categoría', ocultarEnMovil: true },
    { clave: 'publicada', titulo: 'Estado' },
    {
        clave: 'orden',
        titulo: 'Orden',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

const dialogoAbierto = ref(false);
const editada = ref<PreguntaFila | null>(null);
const formulario = useForm({
    pregunta: '',
    respuesta: '',
    categoria: '',
    orden: 0,
    publicada: false,
});

function abrir(pregunta: PreguntaFila | null): void {
    editada.value = pregunta;
    formulario.clearErrors();
    formulario.pregunta = pregunta?.pregunta ?? '';
    formulario.respuesta = pregunta?.respuesta ?? '';
    formulario.categoria = pregunta?.categoria ?? '';
    formulario.orden = pregunta?.orden ?? 0;
    formulario.publicada = pregunta?.publicada ?? false;
    dialogoAbierto.value = true;
}

function guardar(): void {
    const pregunta = editada.value;
    const opciones = {
        preserveScroll: true,
        onSuccess: () => {
            dialogoAbierto.value = false;
        },
    };

    if (pregunta) {
        formulario.put(update.url(pregunta.id), opciones);
    } else {
        formulario.post(store.url(), opciones);
    }
}

const porEliminar = ref<PreguntaFila | null>(null);
const confirmacionAbierta = ref(false);
const eliminando = ref(false);

function pedirEliminacion(pregunta: PreguntaFila): void {
    porEliminar.value = pregunta;
    confirmacionAbierta.value = true;
}

function eliminar(): void {
    if (!porEliminar.value) {
        return;
    }

    router.visit(destroy(porEliminar.value.id), {
        preserveScroll: true,
        onStart: () => (eliminando.value = true),
        onFinish: () => {
            eliminando.value = false;
            confirmacionAbierta.value = false;
        },
    });
}
</script>

<template>
    <Head title="Preguntas frecuentes" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Preguntas frecuentes"
            descripcion="Preguntas y respuestas en texto plano, agrupables por categoría."
        >
            <template #acciones>
                <Button type="button" size="sm" @click="abrir(null)">
                    <Plus />
                    Nueva pregunta
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 py-4 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="preguntas"
                etiqueta="Preguntas frecuentes"
            >
                <template #celda-pregunta="{ fila }">
                    <span class="font-medium text-foreground">{{
                        fila.pregunta
                    }}</span>
                    <span
                        class="block max-w-xl truncate text-xs text-muted-foreground"
                        >{{ fila.respuesta }}</span
                    >
                </template>
                <template #celda-categoria="{ fila }">
                    <span class="text-muted-foreground">{{
                        fila.categoria ?? 'Sin categoría'
                    }}</span>
                </template>
                <template #celda-publicada="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.publicada ? 'Publicada' : 'Borrador'"
                        :tono="fila.publicada ? 'exito' : 'neutro'"
                    />
                </template>
                <template #celda-acciones="{ fila }">
                    <div class="flex justify-end gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7"
                            @click="abrir(fila)"
                        >
                            Editar
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7 text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                            @click="pedirEliminacion(fila)"
                        >
                            Eliminar
                        </Button>
                    </div>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="CircleHelp"
                        titulo="Aún no hay preguntas frecuentes"
                    />
                </template>
            </DataTable>
        </div>

        <Dialog v-model:open="dialogoAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle class="text-base">
                        {{ editada ? 'Editar pregunta' : 'Nueva pregunta' }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        Texto plano: los saltos de línea se respetan; no se
                        admite HTML.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-pregunta"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Pregunta"
                        :error="formulario.errors.pregunta"
                        requerido
                        class="sm:col-span-2"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.pregunta"
                            maxlength="300"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Respuesta"
                        :error="formulario.errors.respuesta"
                        requerido
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.respuesta"
                            rows="5"
                            maxlength="5000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Categoría"
                        :error="formulario.errors.categoria"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.categoria"
                            maxlength="80"
                            list="categorias-preguntas"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                        <datalist id="categorias-preguntas">
                            <option
                                v-for="categoria in categorias"
                                :key="categoria"
                                :value="categoria"
                            />
                        </datalist>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Orden"
                        :error="formulario.errors.orden"
                    >
                        <Input
                            :id="id"
                            v-model.number="formulario.orden"
                            type="number"
                            min="0"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 max-w-28 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                    <label
                        class="flex items-center gap-2 text-compacto sm:col-span-2"
                    >
                        <Checkbox v-model="formulario.publicada" />
                        Publicada
                    </label>
                </form>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="dialogoAbierto = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="formulario-pregunta"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        Guardar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <DialogoConfirmacion
            v-model:open="confirmacionAbierta"
            titulo="¿Eliminar la pregunta?"
            :descripcion="porEliminar?.pregunta"
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
