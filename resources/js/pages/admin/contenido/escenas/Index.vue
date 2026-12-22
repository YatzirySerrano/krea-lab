<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus, Workflow } from '@lucide/vue';
import { ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorMedio from '@/components/contenido/admin/SelectorMedio.vue';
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
} from '@/routes/admin/contenido/escenas';
import type { ColumnaTabla } from '@/types';
import type { EscenaFila, MedioSimple } from '@/types/contenidoAdmin';

defineProps<{
    escenas: EscenaFila[];
    medios: MedioSimple[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Escenas del proceso', href: index() }],
    },
});

const columnas: ColumnaTabla[] = [
    { clave: 'palabra', titulo: 'Escena' },
    { clave: 'visible', titulo: 'Visibilidad' },
    {
        clave: 'orden',
        titulo: 'Orden',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

const dialogoAbierto = ref(false);
const editada = ref<EscenaFila | null>(null);
const formulario = useForm({
    palabra: '',
    frase: '',
    archivo_medio_id: '',
    orden: 0,
    visible: true,
});

function abrir(escena: EscenaFila | null): void {
    editada.value = escena;
    formulario.clearErrors();
    formulario.palabra = escena?.palabra ?? '';
    formulario.frase = escena?.frase ?? '';
    formulario.archivo_medio_id =
        escena?.archivo_medio_id === null || escena === null
            ? ''
            : String(escena.archivo_medio_id);
    formulario.orden = escena?.orden ?? 0;
    formulario.visible = escena?.visible ?? true;
    dialogoAbierto.value = true;
}

function guardar(): void {
    const escena = editada.value;
    const opciones = {
        preserveScroll: true,
        onSuccess: () => {
            dialogoAbierto.value = false;
        },
    };

    if (escena) {
        formulario.put(update.url(escena.id), opciones);
    } else {
        formulario.post(store.url(), opciones);
    }
}

const porEliminar = ref<EscenaFila | null>(null);
const confirmacionAbierta = ref(false);
const eliminando = ref(false);

function pedirEliminacion(escena: EscenaFila): void {
    porEliminar.value = escena;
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
    <Head title="Escenas del proceso" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Escenas del proceso"
            descripcion="Palabra, frase e imagen de cada paso de la sección «proceso»."
        >
            <template #acciones>
                <Button type="button" size="sm" @click="abrir(null)">
                    <Plus />
                    Nueva escena
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 py-4 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="escenas"
                etiqueta="Escenas del proceso"
            >
                <template #celda-palabra="{ fila }">
                    <div class="flex min-w-0 items-center gap-2">
                        <img
                            v-if="fila.miniatura"
                            :src="fila.miniatura"
                            alt=""
                            class="size-8 rounded-sm border object-cover"
                            loading="lazy"
                        />
                        <div class="min-w-0">
                            <span class="font-medium text-foreground">{{
                                fila.palabra
                            }}</span>
                            <span
                                class="block truncate text-xs text-muted-foreground"
                                >{{ fila.frase }}</span
                            >
                        </div>
                    </div>
                </template>
                <template #celda-visible="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.visible ? 'Visible' : 'Oculta'"
                        :tono="fila.visible ? 'exito' : 'neutro'"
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
                        :icono="Workflow"
                        titulo="Aún no hay escenas"
                    />
                </template>
            </DataTable>
        </div>

        <Dialog v-model:open="dialogoAbierto">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle class="text-base">
                        {{
                            editada
                                ? `Editar «${editada.palabra}»`
                                : 'Nueva escena'
                        }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        Se muestran en orden ascendente.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-escena"
                    class="grid gap-4"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Palabra"
                        :error="formulario.errors.palabra"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.palabra"
                            maxlength="60"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Frase"
                        :error="formulario.errors.frase"
                        requerido
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.frase"
                            rows="2"
                            maxlength="240"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Imagen o video"
                        :error="formulario.errors.archivo_medio_id"
                        opcional
                    >
                        <SelectorMedio
                            :id="id"
                            v-model="formulario.archivo_medio_id"
                            :medios="medios"
                            :invalido="invalido"
                            :described-by="describedBy"
                        />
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
                    <label class="flex items-center gap-2 text-compacto">
                        <Checkbox v-model="formulario.visible" />
                        Visible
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
                        form="formulario-escena"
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
            :titulo="
                porEliminar
                    ? `¿Eliminar «${porEliminar.palabra}»?`
                    : '¿Eliminar la escena?'
            "
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
