<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ChevronDown, Percent, Plus } from '@lucide/vue';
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
import { index as configuracionIndex } from '@/routes/admin/configuracion';
import {
    destroy,
    index,
    store,
    update,
} from '@/routes/admin/configuracion/impuestos';
import type { ColumnaTabla } from '@/types';
import type { ImpuestoFila, TipoImpuesto } from '@/types/configuracion';

defineProps<{
    impuestos: ImpuestoFila[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Configuración', href: configuracionIndex() },
            { title: 'Impuestos', href: index() },
        ],
    },
});

const page = usePage();
const errorRegistro = computed(
    () => (page.props.errors as Record<string, string | undefined>).registro,
);

const tipos: Record<TipoImpuesto, string> = {
    traslado: 'Trasladado',
    retencion: 'Retenido',
};

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Impuesto' },
    { clave: 'clave', titulo: 'Clave', ocultarEnMovil: true },
    { clave: 'tipo', titulo: 'Tipo', ocultarEnMovil: true },
    { clave: 'porcentaje', titulo: 'Tasa', alineacion: 'derecha' },
    { clave: 'activo', titulo: 'Estado' },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

type DatosImpuesto = {
    nombre: string;
    clave: string;
    tipo: TipoImpuesto;
    porcentaje: string;
    activo: boolean;
};

const formulario = useForm<DatosImpuesto>({
    nombre: '',
    clave: '',
    tipo: 'traslado',
    porcentaje: '',
    activo: true,
});

const editando = ref<ImpuestoFila | null>(null);
const dialogoFormulario = ref(false);

function abrirNuevo(): void {
    editando.value = null;
    formulario.defaults({
        nombre: '',
        clave: '',
        tipo: 'traslado',
        porcentaje: '',
        activo: true,
    });
    formulario.reset();
    formulario.clearErrors();
    dialogoFormulario.value = true;
}

function abrirEdicion(impuesto: ImpuestoFila): void {
    editando.value = impuesto;
    formulario.defaults({
        nombre: impuesto.nombre,
        clave: impuesto.clave,
        tipo: impuesto.tipo,
        porcentaje: impuesto.porcentaje,
        activo: impuesto.activo,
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

const impuestoPorEliminar = ref<ImpuestoFila | null>(null);
const dialogoEliminar = ref(false);
const eliminando = ref(false);

function pedirEliminacion(impuesto: ImpuestoFila): void {
    impuestoPorEliminar.value = impuesto;
    dialogoEliminar.value = true;
}

function eliminar(): void {
    if (!impuestoPorEliminar.value) {
        return;
    }

    router.visit(destroy(impuestoPorEliminar.value.id), {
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
    <Head title="Impuestos" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Impuestos"
            descripcion="Impuestos trasladados y retenidos que se asignan a productos y compras."
        >
            <template #acciones>
                <Button size="sm" @click="abrirNuevo">
                    <Plus />
                    Nuevo impuesto
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 py-4 md:px-6">
            <Aviso
                tono="advertencia"
                titulo="Tasas definidas por el negocio"
                class="mx-4 md:mx-0"
            >
                El sistema no trae tasas precargadas. La persona dueña del
                negocio define cada impuesto y su tasa, y debe confirmarlos con
                su contador antes de usarlos.
            </Aviso>

            <Aviso v-if="errorRegistro" tono="peligro" class="mx-4 md:mx-0">
                {{ errorRegistro }}
            </Aviso>

            <DataTable
                :columnas="columnas"
                :filas="impuestos"
                etiqueta="Impuestos"
            >
                <template #celda-nombre="{ fila }">
                    <span class="font-medium">{{ fila.nombre }}</span>
                </template>
                <template #celda-clave="{ fila }">
                    <span class="font-mono text-xs">{{ fila.clave }}</span>
                </template>
                <template #celda-tipo="{ fila }">
                    {{ tipos[fila.tipo] ?? fila.tipo }}
                </template>
                <template #celda-porcentaje="{ fila }">
                    {{ fila.porcentaje }} %
                </template>
                <template #celda-activo="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.activo ? 'Activo' : 'Inactivo'"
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
                            v-if="!fila.en_uso"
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
                        :icono="Percent"
                        titulo="Aún no hay impuestos"
                        descripcion="Agrega los impuestos que te indique tu contador."
                    />
                </template>
            </DataTable>
        </div>

        <Dialog v-model:open="dialogoFormulario">
            <DialogContent class="gap-5 sm:max-w-lg">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">
                        {{ editando ? 'Editar impuesto' : 'Nuevo impuesto' }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        Captura la tasa como porcentaje; se guarda como fracción
                        exacta (16 % = 0.160000).
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-impuesto"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <Aviso
                        v-if="editando?.en_uso"
                        tono="advertencia"
                        class="sm:col-span-2"
                    >
                        Este impuesto está asignado a productos. Cambiar la tasa
                        afecta los cálculos futuros; los documentos ya emitidos
                        conservan la tasa con que se capturaron.
                    </Aviso>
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
                            maxlength="80"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Clave"
                        ayuda="Única; se guarda en mayúsculas."
                        :error="formulario.errors.clave"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.clave"
                            name="clave"
                            autocomplete="off"
                            maxlength="30"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono uppercase md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Tipo"
                        :error="formulario.errors.tipo"
                        requerido
                    >
                        <div class="relative">
                            <select
                                :id="id"
                                v-model="formulario.tipo"
                                name="tipo"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="h-8 w-full appearance-none rounded-md border border-input bg-transparent py-0 pr-8 pl-2.5 text-compacto text-foreground shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive dark:bg-input/30"
                            >
                                <option
                                    v-for="(etiqueta, valor) in tipos"
                                    :key="valor"
                                    :value="valor"
                                >
                                    {{ etiqueta }}
                                </option>
                            </select>
                            <ChevronDown
                                class="pointer-events-none absolute top-1/2 right-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </div>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Tasa (%)"
                        ayuda="Entre 0 y 100, hasta 4 decimales."
                        :error="formulario.errors.porcentaje"
                        requerido
                    >
                        <div class="relative">
                            <Input
                                :id="id"
                                v-model="formulario.porcentaje"
                                name="porcentaje"
                                inputmode="decimal"
                                autocomplete="off"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                data-numerico
                                class="h-8 pr-7 md:text-compacto"
                            />
                            <span
                                class="pointer-events-none absolute top-1/2 right-2.5 -translate-y-1/2 text-compacto text-muted-foreground"
                                aria-hidden="true"
                                >%</span
                            >
                        </div>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, describedBy }"
                        etiqueta="Activo"
                        ayuda="Los impuestos inactivos no se ofrecen en capturas nuevas."
                        :error="formulario.errors.activo"
                        class="sm:col-span-2"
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
                        form="formulario-impuesto"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        {{ editando ? 'Guardar cambios' : 'Crear impuesto' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <DialogoConfirmacion
            v-model:open="dialogoEliminar"
            :titulo="
                impuestoPorEliminar
                    ? `¿Eliminar el impuesto «${impuestoPorEliminar.nombre}»?`
                    : '¿Eliminar el impuesto?'
            "
            descripcion="Esta acción no se puede deshacer. Los impuestos asignados a productos no se eliminan: se desactivan."
            texto-confirmar="Eliminar impuesto"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
