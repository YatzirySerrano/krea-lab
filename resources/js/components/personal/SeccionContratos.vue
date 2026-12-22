<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Download, FileSignature, Plus } from '@lucide/vue';
import { ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import { claseSelect, fechaLegible } from '@/components/personal/formato';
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
import { Textarea } from '@/components/ui/textarea';
import {
    descargar,
    store,
    update,
} from '@/routes/admin/personal/empleados/contratos';
import type { ColumnaTabla, OpcionSelector } from '@/types';
import type { ContratoEmpleado } from '@/types/personal';

const props = defineProps<{
    empleadoId: number;
    contratos: ContratoEmpleado[];
    puedeGestionar: boolean;
    puedeVerArchivos: boolean;
    puedeAdjuntar: boolean;
    tiposContrato: OpcionSelector[];
    extensiones: string[];
}>();

const columnas: ColumnaTabla[] = [
    { clave: 'tipo_etiqueta', titulo: 'Tipo' },
    { clave: 'vigencia', titulo: 'Vigencia' },
    { clave: 'archivo', titulo: 'Archivo firmado', ocultarEnMovil: true },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

const formulario = useForm({
    tipo: 'tiempo_indeterminado',
    fecha_inicio: '',
    fecha_fin: '',
    notas: '',
    archivo: null as File | null,
});
const editando = ref<ContratoEmpleado | null>(null);
const dialogo = ref(false);

function abrir(contrato: ContratoEmpleado | null): void {
    editando.value = contrato;
    formulario.defaults({
        tipo: contrato?.tipo ?? 'tiempo_indeterminado',
        fecha_inicio: contrato?.fecha_inicio ?? '',
        fecha_fin: contrato?.fecha_fin ?? '',
        notas: contrato?.notas ?? '',
        archivo: null,
    });
    formulario.reset();
    formulario.clearErrors();
    dialogo.value = true;
}

function alElegirArchivo(evento: Event): void {
    formulario.archivo = (evento.target as HTMLInputElement).files?.[0] ?? null;
}

function guardar(): void {
    const opciones = {
        preserveScroll: true,
        forceFormData: formulario.archivo !== null,
        onSuccess: () => {
            dialogo.value = false;
        },
    };

    if (editando.value === null) {
        formulario
            .transform((datos) => datos)
            .submit(store(props.empleadoId), opciones);

        return;
    }

    // Los archivos viajan por POST con suplantación de método (PUT).
    formulario
        .transform((datos) => ({ ...datos, _method: 'put' }))
        .post(
            update.url({
                empleado: props.empleadoId,
                contrato: editando.value.id,
            }),
            opciones,
        );
}
</script>

<template>
    <section class="rounded-md border bg-surface" aria-labelledby="titulo-con">
        <div
            class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
        >
            <h2 id="titulo-con" class="text-compacto font-medium">Contratos</h2>
            <Button
                v-if="puedeGestionar"
                type="button"
                variant="outline"
                size="sm"
                class="h-7"
                @click="abrir(null)"
            >
                <Plus />
                Registrar contrato
            </Button>
        </div>
        <DataTable
            :columnas="columnas"
            :filas="contratos"
            etiqueta="Contratos del empleado"
        >
            <template #celda-vigencia="{ fila }">
                <span class="whitespace-nowrap"
                    >{{ fechaLegible(fila.fecha_inicio) }} –
                    {{
                        fila.fecha_fin
                            ? fechaLegible(fila.fecha_fin)
                            : 'sin término'
                    }}</span
                >
                <span
                    v-if="fila.notas"
                    class="block text-xs text-muted-foreground"
                    >{{ fila.notas }}</span
                >
            </template>
            <template #celda-archivo="{ fila }">
                <template v-if="fila.tiene_archivo">
                    <a
                        v-if="puedeVerArchivos"
                        :href="
                            descargar.url({
                                empleado: empleadoId,
                                contrato: fila.id,
                            })
                        "
                        class="inline-flex items-center gap-1 hover:underline"
                    >
                        <Download class="size-3.5" />
                        {{ fila.archivo_nombre ?? 'Descargar' }}
                    </a>
                    <span v-else class="text-muted-foreground"
                        >Adjunto (requiere permiso de documentos)</span
                    >
                </template>
                <span v-else class="text-muted-foreground">Sin archivo</span>
            </template>
            <template #celda-acciones="{ fila }">
                <Button
                    v-if="puedeGestionar"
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
                    :icono="FileSignature"
                    titulo="Sin contratos registrados"
                />
            </template>
        </DataTable>

        <Dialog v-model:open="dialogo">
            <DialogContent class="gap-5 sm:max-w-lg">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">{{
                        editando ? 'Editar contrato' : 'Registrar contrato'
                    }}</DialogTitle>
                    <DialogDescription class="text-compacto">
                        Clasificación interna del contrato. No sustituye la
                        revisión legal del documento.
                    </DialogDescription>
                </DialogHeader>
                <form
                    id="formulario-contrato"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Tipo"
                        :error="formulario.errors.tipo"
                        requerido
                        class="sm:col-span-2"
                    >
                        <select
                            :id="id"
                            v-model="formulario.tipo"
                            :class="claseSelect"
                        >
                            <option
                                v-for="opcion in tiposContrato"
                                :key="opcion.valor"
                                :value="opcion.valor"
                            >
                                {{ opcion.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Inicio"
                        :error="formulario.errors.fecha_inicio"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha_inicio"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Término"
                        :error="formulario.errors.fecha_fin"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha_fin"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Notas"
                        :error="formulario.errors.notas"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.notas"
                            rows="2"
                            maxlength="1000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-if="puedeAdjuntar"
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Archivo firmado"
                        :error="formulario.errors.archivo"
                        :ayuda="
                            editando?.tiene_archivo
                                ? 'Subir un archivo reemplaza el actual (el anterior se conserva en el almacenamiento).'
                                : 'PDF o imagen de hasta 10 MB.'
                        "
                        opcional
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
                        form="formulario-contrato"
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
