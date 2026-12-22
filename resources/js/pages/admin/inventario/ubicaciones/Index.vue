<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { MapPin, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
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
import { index as almacenesIndex } from '@/routes/admin/inventario/almacenes';
import {
    destroy,
    index,
    store,
    update,
} from '@/routes/admin/inventario/almacenes/ubicaciones';
import type { BreadcrumbItem, ColumnaTabla, OpcionSelector } from '@/types';
import type { UbicacionFila } from '@/types/inventario';

const props = defineProps<{
    almacen: { id: number; nombre: string; clave: string; activo: boolean };
    ubicaciones: UbicacionFila[];
    tipos: OpcionSelector[];
}>();

defineOptions({
    layout: (paginaProps: { almacen: { id: number; nombre: string } }) => ({
        breadcrumbs: [
            { title: 'Almacenes', href: almacenesIndex() },
            {
                title: `Ubicaciones de ${paginaProps.almacen.nombre}`,
                href: index(paginaProps.almacen.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

const page = usePage();
const errorGeneral = computed(
    () => (page.props.errors as Record<string, string | undefined>).ubicacion,
);

const columnas: ColumnaTabla[] = [
    { clave: 'codigo', titulo: 'Código' },
    { clave: 'nombre', titulo: 'Nombre' },
    { clave: 'tipo_etiqueta', titulo: 'Tipo', ocultarEnMovil: true },
    {
        clave: 'articulos_con_existencia',
        titulo: 'Artículos con existencia',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'activo', titulo: 'Estado' },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

type DatosUbicacion = {
    codigo: string;
    nombre: string;
    tipo: string;
    activo: boolean;
};

const vacio = (): DatosUbicacion => ({
    codigo: '',
    nombre: '',
    tipo: props.tipos[0]?.valor ?? '',
    activo: true,
});

const formulario = useForm<DatosUbicacion>(vacio());
const editando = ref<UbicacionFila | null>(null);
const dialogoFormulario = ref(false);

function abrirNuevo(): void {
    editando.value = null;
    formulario.defaults(vacio());
    formulario.reset();
    formulario.clearErrors();
    dialogoFormulario.value = true;
}

function abrirEdicion(ubicacion: UbicacionFila): void {
    editando.value = ubicacion;
    formulario.defaults({
        codigo: ubicacion.codigo,
        nombre: ubicacion.nombre,
        tipo: ubicacion.tipo,
        activo: ubicacion.activo,
    });
    formulario.reset();
    formulario.clearErrors();
    dialogoFormulario.value = true;
}

function guardar(): void {
    const destino = editando.value
        ? update({ almacen: props.almacen.id, ubicacion: editando.value.id })
        : store(props.almacen.id);

    formulario.submit(destino, {
        preserveScroll: true,
        onSuccess: () => {
            dialogoFormulario.value = false;
        },
    });
}

const ubicacionPorEliminar = ref<UbicacionFila | null>(null);
const dialogoEliminar = ref(false);
const eliminando = ref(false);

function pedirEliminacion(ubicacion: UbicacionFila): void {
    ubicacionPorEliminar.value = ubicacion;
    dialogoEliminar.value = true;
}

function eliminar(): void {
    if (!ubicacionPorEliminar.value) {
        return;
    }

    router.visit(
        destroy({
            almacen: props.almacen.id,
            ubicacion: ubicacionPorEliminar.value.id,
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
    <Head :title="`Ubicaciones de ${almacen.nombre}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="`Ubicaciones de ${almacen.nombre}`"
            descripcion="Zonas, estantes y contenedores dentro del almacén. Son opcionales al registrar movimientos; una ubicación con existencia no puede desactivarse."
        >
            <template #default>
                <p class="font-mono text-xs text-muted-foreground">
                    {{ almacen.clave }}
                </p>
            </template>
            <template #acciones>
                <Button size="sm" @click="abrirNuevo">
                    <Plus />
                    Nueva ubicación
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 py-4 md:px-6">
            <Aviso
                v-if="!almacen.activo"
                tono="advertencia"
                class="mx-4 md:mx-0"
            >
                El almacén está inactivo: sus ubicaciones no aparecen al
                registrar movimientos.
            </Aviso>
            <Aviso v-if="errorGeneral" tono="peligro" class="mx-4 md:mx-0">
                {{ errorGeneral }}
            </Aviso>

            <DataTable
                :columnas="columnas"
                :filas="ubicaciones"
                etiqueta="Ubicaciones del almacén"
            >
                <template #celda-codigo="{ fila }">
                    <span class="font-mono text-xs">{{ fila.codigo }}</span>
                </template>
                <template #celda-nombre="{ fila }">
                    <span class="font-medium">{{ fila.nombre }}</span>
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
                            @click="abrirEdicion(fila)"
                        >
                            Editar
                        </Button>
                        <Button
                            v-if="fila.activo"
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
                        :icono="MapPin"
                        titulo="Sin ubicaciones internas"
                        descripcion="Sin ubicaciones, las existencias se registran a nivel almacén."
                    />
                </template>
            </DataTable>
        </div>

        <Dialog v-model:open="dialogoFormulario">
            <DialogContent class="gap-5 sm:max-w-lg">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">
                        {{ editando ? 'Editar ubicación' : 'Nueva ubicación' }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        El código es único dentro de {{ almacen.nombre }}.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-ubicacion"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Código"
                        :error="formulario.errors.codigo"
                        ayuda="Letras, números, punto y guiones. Ej.: A-01"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.codigo"
                            autocomplete="off"
                            maxlength="30"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono uppercase md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Tipo"
                        :error="formulario.errors.tipo"
                        requerido
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="formulario.tipo"
                            :opciones="tipos"
                            etiqueta="Tipo de ubicación"
                            texto-todos="Selecciona…"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre"
                        :error="formulario.errors.nombre"
                        requerido
                        class="sm:col-span-2"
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
                    <div class="flex flex-col gap-1 sm:col-span-2">
                        <label
                            class="flex items-center justify-between gap-3 text-compacto"
                        >
                            <span>Activa</span>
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
                        form="formulario-ubicacion"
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
            titulo="¿Eliminar ubicación?"
            :descripcion="
                ubicacionPorEliminar
                    ? `Si «${ubicacionPorEliminar.codigo}» tiene movimientos o conteos se desactivará en lugar de eliminarse. Con existencia no puede eliminarse.`
                    : undefined
            "
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
