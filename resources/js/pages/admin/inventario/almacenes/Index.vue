<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Plus, Warehouse } from '@lucide/vue';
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
import {
    destroy,
    index,
    store,
    update,
} from '@/routes/admin/inventario/almacenes';
import { index as ubicacionesIndex } from '@/routes/admin/inventario/almacenes/ubicaciones';
import type { ColumnaTabla } from '@/types';
import type { AlmacenFila } from '@/types/inventario';

defineProps<{
    almacenes: AlmacenFila[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Almacenes', href: index() }],
    },
});

const page = usePage();
const errorAlmacen = computed(
    () => (page.props.errors as Record<string, string | undefined>).almacen,
);

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Almacén' },
    { clave: 'clave', titulo: 'Clave' },
    { clave: 'direccion', titulo: 'Dirección', ocultarEnMovil: true },
    {
        clave: 'articulos_con_existencia',
        titulo: 'Artículos con existencia',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'ubicaciones',
        titulo: 'Ubicaciones',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'activo', titulo: 'Estado' },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

type DatosAlmacen = {
    nombre: string;
    clave: string;
    direccion: string;
    es_predeterminado: boolean;
    activo: boolean;
};

const vacio: DatosAlmacen = {
    nombre: '',
    clave: '',
    direccion: '',
    es_predeterminado: false,
    activo: true,
};

const formulario = useForm<DatosAlmacen>({ ...vacio });
const editando = ref<AlmacenFila | null>(null);
const dialogoFormulario = ref(false);

function abrirNuevo(): void {
    editando.value = null;
    formulario.defaults({ ...vacio });
    formulario.reset();
    formulario.clearErrors();
    dialogoFormulario.value = true;
}

function abrirEdicion(almacen: AlmacenFila): void {
    editando.value = almacen;
    formulario.defaults({
        nombre: almacen.nombre,
        clave: almacen.clave,
        direccion: almacen.direccion ?? '',
        es_predeterminado: almacen.es_predeterminado,
        activo: almacen.activo,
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

const almacenPorEliminar = ref<AlmacenFila | null>(null);
const dialogoEliminar = ref(false);
const eliminando = ref(false);

function pedirEliminacion(almacen: AlmacenFila): void {
    almacenPorEliminar.value = almacen;
    dialogoEliminar.value = true;
}

function eliminar(): void {
    if (!almacenPorEliminar.value) {
        return;
    }

    router.visit(destroy(almacenPorEliminar.value.id), {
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
    <Head title="Almacenes" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Almacenes"
            descripcion="Ubicaciones físicas donde se guardan materiales y productos. Un almacén con historia se desactiva en lugar de eliminarse."
        >
            <template #acciones>
                <Button size="sm" @click="abrirNuevo">
                    <Plus />
                    Nuevo almacén
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 py-4 md:px-6">
            <Aviso v-if="errorAlmacen" tono="peligro" class="mx-4 md:mx-0">
                {{ errorAlmacen }}
            </Aviso>

            <DataTable
                :columnas="columnas"
                :filas="almacenes"
                etiqueta="Almacenes"
            >
                <template #celda-nombre="{ fila }">
                    <span class="font-medium">{{ fila.nombre }}</span>
                    <span
                        v-if="fila.es_predeterminado"
                        class="ml-2 text-xs text-muted-foreground"
                        >Predeterminado</span
                    >
                </template>
                <template #celda-clave="{ fila }">
                    <span class="font-mono text-xs">{{ fila.clave }}</span>
                </template>
                <template #celda-direccion="{ fila }">
                    <span class="whitespace-normal">{{
                        fila.direccion ?? '—'
                    }}</span>
                </template>
                <template #celda-activo="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.activo ? 'Activo' : 'Inactivo'"
                        :tono="fila.activo ? 'exito' : 'neutro'"
                    />
                </template>
                <template #celda-ubicaciones="{ fila }">
                    <Link
                        :href="ubicacionesIndex(fila.id)"
                        class="tabular-nums hover:underline"
                        >{{ fila.ubicaciones }}</Link
                    >
                </template>
                <template #celda-acciones="{ fila }">
                    <div class="flex justify-end gap-1">
                        <Button as-child variant="ghost" size="sm" class="h-7">
                            <Link :href="ubicacionesIndex(fila.id)"
                                >Ubicaciones</Link
                            >
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7"
                            @click="abrirEdicion(fila)"
                        >
                            Editar
                        </Button>
                        <Button
                            v-if="!fila.es_predeterminado && fila.activo"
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
                        :icono="Warehouse"
                        titulo="Aún no hay almacenes"
                        descripcion="Registra al menos un almacén para capturar existencias y recibir compras."
                    />
                </template>
            </DataTable>
        </div>

        <Dialog v-model:open="dialogoFormulario">
            <DialogContent class="gap-5 sm:max-w-lg">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">
                        {{ editando ? 'Editar almacén' : 'Nuevo almacén' }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        Solo un almacén puede ser el predeterminado; al marcar
                        este, se desmarca el anterior.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-almacen"
                    class="grid gap-4 sm:grid-cols-2"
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
                            autocomplete="off"
                            maxlength="100"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Clave"
                        :error="formulario.errors.clave"
                        ayuda="Letras, números y guiones. Ej.: ALM-CENTRO"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.clave"
                            autocomplete="off"
                            maxlength="20"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono uppercase md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Dirección"
                        :error="formulario.errors.direccion"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.direccion"
                            rows="2"
                            maxlength="500"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <div class="flex flex-col gap-3 sm:col-span-2">
                        <label
                            class="flex items-center justify-between gap-3 text-compacto"
                        >
                            <span>
                                Almacén predeterminado
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Se propone al recibir compras y registrar
                                    movimientos.</span
                                >
                            </span>
                            <Switch v-model="formulario.es_predeterminado" />
                        </label>
                        <p
                            v-if="formulario.errors.es_predeterminado"
                            class="text-xs text-danger-foreground"
                        >
                            {{ formulario.errors.es_predeterminado }}
                        </p>
                        <label
                            class="flex items-center justify-between gap-3 text-compacto"
                        >
                            <span>Activo</span>
                            <Switch v-model="formulario.activo" />
                        </label>
                        <p
                            v-if="formulario.errors.activo"
                            class="text-xs text-danger-foreground"
                        >
                            {{ formulario.errors.activo }}
                        </p>
                    </div>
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
                        form="formulario-almacen"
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
            v-model:open="dialogoEliminar"
            titulo="¿Eliminar almacén?"
            :descripcion="
                almacenPorEliminar
                    ? `Si «${almacenPorEliminar.nombre}» tiene existencias, movimientos o compras, se desactivará en lugar de eliminarse.`
                    : undefined
            "
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
