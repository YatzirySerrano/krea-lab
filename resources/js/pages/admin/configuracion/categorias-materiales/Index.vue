<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Plus, Shapes } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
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
import { Textarea } from '@/components/ui/textarea';
import { index as configuracionIndex } from '@/routes/admin/configuracion';
import {
    destroy,
    index,
    store,
    update,
} from '@/routes/admin/configuracion/categorias';
import type { ColumnaTabla } from '@/types';
import type { CategoriaMaterialFila } from '@/types/configuracion';

defineProps<{
    categorias: CategoriaMaterialFila[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Configuración', href: configuracionIndex() },
            { title: 'Categorías de materiales', href: index() },
        ],
    },
});

const page = usePage();
const errorRegistro = computed(
    () => (page.props.errors as Record<string, string | undefined>).registro,
);

const formatoNumero = new Intl.NumberFormat('es-MX');

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Categoría' },
    { clave: 'materiales', titulo: 'Materiales', alineacion: 'derecha' },
    { clave: 'activo', titulo: 'Estado' },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

type DatosCategoria = {
    nombre: string;
    descripcion: string;
    activo: boolean;
};

const formulario = useForm<DatosCategoria>({
    nombre: '',
    descripcion: '',
    activo: true,
});

const editando = ref<CategoriaMaterialFila | null>(null);
const dialogoFormulario = ref(false);

function abrirFormulario(categoria: CategoriaMaterialFila | null): void {
    editando.value = categoria;
    formulario.defaults({
        nombre: categoria?.nombre ?? '',
        descripcion: categoria?.descripcion ?? '',
        activo: categoria?.activo ?? true,
    });
    formulario.reset();
    formulario.clearErrors();
    dialogoFormulario.value = true;
}

function guardar(): void {
    const destino = editando.value ? update(editando.value.id) : store();

    formulario.submit(destino, {
        preserveScroll: true,
        onSuccess: () => {
            dialogoFormulario.value = false;
        },
    });
}

const categoriaPorEliminar = ref<CategoriaMaterialFila | null>(null);
const dialogoEliminar = ref(false);
const eliminando = ref(false);

function pedirEliminacion(categoria: CategoriaMaterialFila): void {
    categoriaPorEliminar.value = categoria;
    dialogoEliminar.value = true;
}

function eliminar(): void {
    if (!categoriaPorEliminar.value) {
        return;
    }

    router.visit(destroy(categoriaPorEliminar.value.id), {
        preserveScroll: true,
        onStart: () => {
            eliminando.value = true;
        },
        onFinish: () => {
            eliminando.value = false;
            dialogoEliminar.value = false;
        },
    });
}
</script>

<template>
    <Head title="Categorías de materiales" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Categorías de materiales"
            descripcion="Clasificación de materiales e insumos del inventario."
        >
            <template #acciones>
                <Button size="sm" @click="abrirFormulario(null)">
                    <Plus />
                    Nueva categoría
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 py-4 md:px-6">
            <Aviso v-if="errorRegistro" tono="peligro" class="mx-4 md:mx-0">
                {{ errorRegistro }}
            </Aviso>

            <DataTable
                :columnas="columnas"
                :filas="categorias"
                etiqueta="Categorías de materiales"
            >
                <template #celda-nombre="{ fila }">
                    <div class="min-w-0 whitespace-normal">
                        <span class="font-medium">{{ fila.nombre }}</span>
                        <span
                            v-if="fila.descripcion"
                            class="block max-w-md text-xs text-muted-foreground"
                            >{{ fila.descripcion }}</span
                        >
                    </div>
                </template>
                <template #celda-materiales="{ fila }">
                    {{ formatoNumero.format(fila.materiales) }}
                </template>
                <template #celda-activo="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.activo ? 'Activa' : 'Inactiva'"
                        :tono="fila.activo ? 'exito' : 'neutro'"
                    />
                </template>
                <template #celda-acciones="{ fila }">
                    <div class="flex justify-end gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7"
                            @click="abrirFormulario(fila)"
                        >
                            Editar
                        </Button>
                        <Button
                            v-if="fila.materiales === 0"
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
                        :icono="Shapes"
                        titulo="Aún no hay categorías de materiales"
                    />
                </template>
            </DataTable>
        </div>

        <Dialog v-model:open="dialogoFormulario">
            <DialogContent class="gap-5 sm:max-w-md">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">
                        {{ editando ? 'Editar categoría' : 'Nueva categoría' }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        El nombre debe ser único.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-categoria"
                    class="grid gap-4"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre"
                        :error="formulario.errors.nombre"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.nombre"
                            name="nombre"
                            autocomplete="off"
                            maxlength="100"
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
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.descripcion"
                            name="descripcion"
                            rows="2"
                            maxlength="255"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, describedBy }"
                        etiqueta="Activa"
                        ayuda="Las categorías inactivas no se ofrecen al registrar materiales."
                        :error="formulario.errors.activo"
                    >
                        <Switch
                            :id="id"
                            v-model="formulario.activo"
                            :aria-describedby="describedBy"
                        />
                    </CampoFormulario>
                </form>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="formulario.processing"
                        @click="dialogoFormulario = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="formulario-categoria"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        {{ editando ? 'Guardar cambios' : 'Crear categoría' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <DialogoConfirmacion
            v-model:open="dialogoEliminar"
            :titulo="
                categoriaPorEliminar
                    ? `¿Eliminar la categoría «${categoriaPorEliminar.nombre}»?`
                    : '¿Eliminar la categoría?'
            "
            descripcion="Esta acción no se puede deshacer. Las categorías con materiales no se eliminan: se desactivan."
            texto-confirmar="Eliminar categoría"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
