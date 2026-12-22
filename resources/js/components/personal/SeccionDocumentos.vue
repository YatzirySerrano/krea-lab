<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Download, FileText, Upload } from '@lucide/vue';
import { ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import { claseSelect, formatearBytes } from '@/components/personal/formato';
import { Button } from '@/components/ui/button';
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
import {
    descargar,
    destroy,
    store,
} from '@/routes/admin/personal/empleados/documentos';
import type { ColumnaTabla, OpcionSelector } from '@/types';
import type { DocumentoEmpleado } from '@/types/personal';

const props = defineProps<{
    empleadoId: number;
    documentos: DocumentoEmpleado[];
    puedeGestionar: boolean;
    tiposDocumento: OpcionSelector[];
    extensiones: string[];
}>();

const columnas: ColumnaTabla[] = [
    { clave: 'titulo', titulo: 'Documento' },
    { clave: 'tipo_etiqueta', titulo: 'Tipo', ocultarEnMovil: true },
    { clave: 'archivo', titulo: 'Archivo', ocultarEnMovil: true },
    { clave: 'fecha', titulo: 'Subido', ocultarEnMovil: true },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

const formulario = useForm({
    archivo: null as File | null,
    tipo: 'identificacion',
    titulo: '',
    notas: '',
});
const dialogo = ref(false);

function abrir(): void {
    formulario.reset();
    formulario.clearErrors();
    dialogo.value = true;
}

function alElegirArchivo(evento: Event): void {
    const entrada = evento.target as HTMLInputElement;
    formulario.archivo = entrada.files?.[0] ?? null;
}

function subir(): void {
    formulario.submit(store(props.empleadoId), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            dialogo.value = false;
        },
    });
}

const porRetirar = ref<DocumentoEmpleado | null>(null);
const dialogoRetirar = ref(false);
const retirando = ref(false);

function pedirRetiro(documento: DocumentoEmpleado): void {
    porRetirar.value = documento;
    dialogoRetirar.value = true;
}

function retirar(): void {
    if (porRetirar.value === null) {
        return;
    }

    router.visit(
        destroy({ empleado: props.empleadoId, documento: porRetirar.value.id }),
        {
            preserveScroll: true,
            onStart: () => {
                retirando.value = true;
            },
            onFinish: () => {
                retirando.value = false;
                dialogoRetirar.value = false;
            },
        },
    );
}
</script>

<template>
    <section class="rounded-md border bg-surface" aria-labelledby="titulo-exp">
        <div
            class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
        >
            <h2 id="titulo-exp" class="text-compacto font-medium">
                Expediente
                <span class="ml-1 text-xs font-normal text-muted-foreground"
                    >Archivos privados; cada descarga queda en la
                    bitácora.</span
                >
            </h2>
            <Button
                v-if="puedeGestionar"
                type="button"
                variant="outline"
                size="sm"
                class="h-7"
                @click="abrir"
            >
                <Upload />
                Subir documento
            </Button>
        </div>
        <DataTable
            :columnas="columnas"
            :filas="documentos"
            etiqueta="Documentos del expediente"
        >
            <template #celda-titulo="{ fila }">
                <span class="font-medium">{{ fila.titulo }}</span>
                <span
                    v-if="fila.notas"
                    class="block text-xs text-muted-foreground"
                    >{{ fila.notas }}</span
                >
            </template>
            <template #celda-archivo="{ fila }">
                <span class="block break-all">{{ fila.nombre_original }}</span>
                <span class="block text-xs text-muted-foreground">{{
                    formatearBytes(fila.tamano_bytes)
                }}</span>
            </template>
            <template #celda-fecha="{ fila }">
                <span class="block">{{ fila.fecha }}</span>
                <span
                    v-if="fila.subido_por"
                    class="block text-xs text-muted-foreground"
                    >{{ fila.subido_por }}</span
                >
            </template>
            <template #celda-acciones="{ fila }">
                <div class="flex justify-end gap-1">
                    <Button as-child variant="ghost" size="sm" class="h-7">
                        <a
                            :href="
                                descargar.url({
                                    empleado: empleadoId,
                                    documento: fila.id,
                                })
                            "
                            :aria-label="`Descargar ${fila.titulo}`"
                        >
                            <Download />
                            Descargar
                        </a>
                    </Button>
                    <Button
                        v-if="puedeGestionar"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-7 text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                        @click="pedirRetiro(fila)"
                        >Retirar</Button
                    >
                </div>
            </template>
            <template #vacio>
                <EstadoVacio
                    :icono="FileText"
                    titulo="El expediente está vacío"
                    descripcion="Sube identificaciones, comprobantes y constancias en PDF o imagen."
                />
            </template>
        </DataTable>

        <Dialog v-model:open="dialogo">
            <DialogContent class="gap-5 sm:max-w-lg">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">Subir documento</DialogTitle>
                    <DialogDescription class="text-compacto">
                        PDF o imagen ({{
                            extensiones.join(', ').toUpperCase()
                        }}) de hasta 10 MB. Se guarda en almacenamiento privado.
                    </DialogDescription>
                </DialogHeader>
                <form
                    id="formulario-documento"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="subir"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Título"
                        :error="formulario.errors.titulo"
                        requerido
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
                        v-slot="{ id }"
                        etiqueta="Tipo"
                        :error="formulario.errors.tipo"
                        requerido
                    >
                        <select
                            :id="id"
                            v-model="formulario.tipo"
                            :class="claseSelect"
                        >
                            <option
                                v-for="opcion in tiposDocumento"
                                :key="opcion.valor"
                                :value="opcion.valor"
                            >
                                {{ opcion.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Archivo"
                        :error="formulario.errors.archivo"
                        requerido
                        class="sm:col-span-2"
                    >
                        <Input
                            :id="id"
                            type="file"
                            :accept="extensiones.map((e) => `.${e}`).join(',')"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-9 md:text-compacto"
                            @change="alElegirArchivo"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Notas"
                        :error="formulario.errors.notas"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.notas"
                            maxlength="500"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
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
                        form="formulario-documento"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        Subir
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <DialogoConfirmacion
            v-model:open="dialogoRetirar"
            :titulo="`¿Retirar «${porRetirar?.titulo ?? ''}» del expediente?`"
            descripcion="El documento deja de mostrarse. El archivo se conserva y la acción queda en la bitácora."
            texto-confirmar="Retirar"
            tono="peligro"
            :procesando="retirando"
            @confirmar="retirar"
        />
    </section>
</template>
