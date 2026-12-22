<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Tags } from '@lucide/vue';
import { ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { claseInput } from '@/components/maquinaria/presentacion';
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
import { Switch } from '@/components/ui/switch';
import { index, store, update } from '@/routes/admin/maquinaria/tipos';
import type { ColumnaTabla } from '@/types';
import type { TipoMaquinaFila } from '@/types/maquinaria';

defineProps<{
    tipos: TipoMaquinaFila[];
    puedeAdministrar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Tipos de máquina', href: index() }],
    },
});

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Tipo' },
    { clave: 'descripcion', titulo: 'Descripción', ocultarEnMovil: true },
    { clave: 'maquinas', titulo: 'Máquinas', alineacion: 'derecha' },
    { clave: 'activo', titulo: 'Estado' },
    { clave: 'acciones', titulo: '', alineacion: 'derecha' },
];

const abierto = ref(false);
const editando = ref<TipoMaquinaFila | null>(null);
const formulario = useForm({ nombre: '', descripcion: '', activo: true });

function abrir(tipo: TipoMaquinaFila | null = null): void {
    editando.value = tipo;
    formulario.clearErrors();
    formulario.nombre = tipo?.nombre ?? '';
    formulario.descripcion = tipo?.descripcion ?? '';
    formulario.activo = tipo?.activo ?? true;
    abierto.value = true;
}

function guardar(): void {
    formulario.submit(editando.value ? update(editando.value.id) : store(), {
        preserveScroll: true,
        onSuccess: () => (abierto.value = false),
    });
}
</script>

<template>
    <Head title="Tipos de máquina" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Tipos de máquina"
            descripcion="Clasificación técnica usada en recetas: una operación puede pedir un tipo y producción asigna la máquina concreta."
        >
            <template v-if="puedeAdministrar" #acciones>
                <Button size="sm" @click="abrir()">
                    <Plus />
                    Nuevo tipo
                </Button>
            </template>
        </PageHeader>

        <div class="px-0 pt-4 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="tipos"
                etiqueta="Tipos de máquina"
            >
                <template #celda-nombre="{ fila }">
                    <span class="font-medium">{{ fila.nombre }}</span>
                    <span
                        class="block font-mono text-xs text-muted-foreground"
                        >{{ fila.clave }}</span
                    >
                </template>
                <template #celda-descripcion="{ fila }">
                    {{ fila.descripcion ?? '—' }}
                </template>
                <template #celda-activo="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.activo ? 'Activo' : 'Inactivo'"
                        :tono="fila.activo ? 'exito' : 'neutro'"
                    />
                </template>
                <template #celda-acciones="{ fila }">
                    <Button
                        v-if="puedeAdministrar"
                        size="icon"
                        variant="ghost"
                        class="size-7"
                        :aria-label="`Editar ${fila.nombre}`"
                        @click="abrir(fila)"
                    >
                        <Pencil />
                    </Button>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Tags"
                        titulo="Aún no hay tipos de máquina"
                    />
                </template>
            </DataTable>
        </div>

        <Dialog v-model:open="abierto">
            <DialogContent class="sm:max-w-md">
                <form
                    class="flex flex-col gap-4"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <DialogHeader>
                        <DialogTitle>{{
                            editando ? 'Editar tipo' : 'Nuevo tipo de máquina'
                        }}</DialogTitle>
                        <DialogDescription>
                            Los tipos no se eliminan: desactívalos para que
                            dejen de ofrecerse.
                        </DialogDescription>
                    </DialogHeader>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre"
                        :error="formulario.errors.nombre"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.nombre"
                            maxlength="120"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Descripción"
                        :error="formulario.errors.descripcion"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.descripcion"
                            maxlength="500"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <label
                        v-if="editando"
                        class="flex items-center gap-2 text-compacto"
                    >
                        <Switch v-model="formulario.activo" />
                        Activo
                    </label>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="abierto = false"
                            >Cancelar</Button
                        >
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="formulario.processing"
                            ><Spinner
                                v-if="formulario.processing"
                            />Guardar</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
