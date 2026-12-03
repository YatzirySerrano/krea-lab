<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ChevronDown, Plus, Ruler } from '@lucide/vue';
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
} from '@/routes/admin/configuracion/unidades';
import type { ColumnaTabla } from '@/types';
import type {
    MagnitudUnidad,
    OpcionMagnitud,
    UnidadMedidaFila,
} from '@/types/configuracion';

defineProps<{
    unidades: UnidadMedidaFila[];
    magnitudes: OpcionMagnitud[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Configuración', href: configuracionIndex() },
            { title: 'Unidades de medida', href: index() },
        ],
    },
});

const page = usePage();
const errorRegistro = computed(
    () => (page.props.errors as Record<string, string | undefined>).registro,
);

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Unidad' },
    { clave: 'clave', titulo: 'Clave' },
    { clave: 'magnitud_etiqueta', titulo: 'Magnitud', ocultarEnMovil: true },
    {
        clave: 'factor_base',
        titulo: 'Factor base',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'decimales',
        titulo: 'Decimales',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'activo', titulo: 'Estado' },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

type DatosUnidad = {
    nombre: string;
    clave: string;
    magnitud: MagnitudUnidad;
    factor_base: string;
    decimales: number;
    activo: boolean;
};

const formulario = useForm<DatosUnidad>({
    nombre: '',
    clave: '',
    magnitud: 'unidad',
    factor_base: '1',
    decimales: 0,
    activo: true,
});

const editando = ref<UnidadMedidaFila | null>(null);
const dialogoFormulario = ref(false);

/**
 * «1000.000000» → «1000»; «0.500000» → «0.5». Solo presentación, sin aritmética.
 */
function sinCerosSobrantes(valor: string): string {
    return valor.includes('.') ? valor.replace(/\.?0+$/, '') : valor;
}

function abrirNuevo(): void {
    editando.value = null;
    formulario.defaults({
        nombre: '',
        clave: '',
        magnitud: 'unidad',
        factor_base: '1',
        decimales: 0,
        activo: true,
    });
    formulario.reset();
    formulario.clearErrors();
    dialogoFormulario.value = true;
}

function abrirEdicion(unidad: UnidadMedidaFila): void {
    editando.value = unidad;
    formulario.defaults({
        nombre: unidad.nombre,
        clave: unidad.clave,
        magnitud: unidad.magnitud,
        factor_base: sinCerosSobrantes(unidad.factor_base),
        decimales: unidad.decimales,
        activo: unidad.activo,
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

const unidadPorEliminar = ref<UnidadMedidaFila | null>(null);
const dialogoEliminar = ref(false);
const eliminando = ref(false);

function pedirEliminacion(unidad: UnidadMedidaFila): void {
    unidadPorEliminar.value = unidad;
    dialogoEliminar.value = true;
}

function eliminar(): void {
    if (!unidadPorEliminar.value) {
        return;
    }

    router.visit(destroy(unidadPorEliminar.value.id), {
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
    <Head title="Unidades de medida" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Unidades de medida"
            descripcion="Unidades para materiales e inventario. El factor base convierte cada unidad a la unidad base de su magnitud (p. ej. 1 kg = 1000 g)."
        >
            <template #acciones>
                <Button size="sm" @click="abrirNuevo">
                    <Plus />
                    Nueva unidad
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 py-4 md:px-6">
            <Aviso v-if="errorRegistro" tono="peligro" class="mx-4 md:mx-0">
                {{ errorRegistro }}
            </Aviso>

            <DataTable
                :columnas="columnas"
                :filas="unidades"
                etiqueta="Unidades de medida"
            >
                <template #celda-nombre="{ fila }">
                    <span class="font-medium">{{ fila.nombre }}</span>
                </template>
                <template #celda-clave="{ fila }">
                    <span class="font-mono text-xs">{{ fila.clave }}</span>
                </template>
                <template #celda-factor_base="{ fila }">
                    {{ sinCerosSobrantes(fila.factor_base) }}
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
                        :icono="Ruler"
                        titulo="Aún no hay unidades de medida"
                    />
                </template>
            </DataTable>
        </div>

        <Dialog v-model:open="dialogoFormulario">
            <DialogContent class="gap-5 sm:max-w-lg">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">
                        {{ editando ? 'Editar unidad' : 'Nueva unidad' }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        La clave se guarda en minúsculas y debe ser única.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-unidad"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <Aviso
                        v-if="editando?.en_uso"
                        tono="advertencia"
                        class="sm:col-span-2"
                    >
                        Esta unidad ya se usa en inventario: su magnitud y
                        factor base no pueden cambiar.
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
                            maxlength="60"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Clave"
                        ayuda="p. ej. kg, m2, pza"
                        :error="formulario.errors.clave"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.clave"
                            name="clave"
                            autocomplete="off"
                            maxlength="20"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono lowercase md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Magnitud"
                        :error="formulario.errors.magnitud"
                        requerido
                    >
                        <div class="relative">
                            <select
                                :id="id"
                                v-model="formulario.magnitud"
                                name="magnitud"
                                :disabled="editando?.en_uso"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="h-8 w-full appearance-none rounded-md border border-input bg-transparent py-0 pr-8 pl-2.5 text-compacto text-foreground shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:bg-surface-sunken disabled:text-muted-foreground aria-invalid:border-destructive dark:bg-input/30"
                            >
                                <option
                                    v-for="opcion in magnitudes"
                                    :key="opcion.valor"
                                    :value="opcion.valor"
                                >
                                    {{ opcion.etiqueta }}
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
                        etiqueta="Factor base"
                        ayuda="Cuántas unidades base equivale; mayor que cero, hasta 6 decimales."
                        :error="formulario.errors.factor_base"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.factor_base"
                            name="factor_base"
                            inputmode="decimal"
                            autocomplete="off"
                            :readonly="editando?.en_uso"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            data-numerico
                            class="h-8 read-only:bg-surface-sunken read-only:text-muted-foreground md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Decimales"
                        ayuda="Decimales con que se capturan y muestran las cantidades (0 a 6)."
                        :error="formulario.errors.decimales"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model.number="formulario.decimales"
                            name="decimales"
                            type="number"
                            min="0"
                            max="6"
                            step="1"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, describedBy }"
                        etiqueta="Activa"
                        ayuda="Las unidades inactivas no se ofrecen en capturas nuevas."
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
                        form="formulario-unidad"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        {{ editando ? 'Guardar cambios' : 'Crear unidad' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <DialogoConfirmacion
            v-model:open="dialogoEliminar"
            :titulo="
                unidadPorEliminar
                    ? `¿Eliminar la unidad «${unidadPorEliminar.nombre}»?`
                    : '¿Eliminar la unidad?'
            "
            descripcion="Esta acción no se puede deshacer. Las unidades en uso no se eliminan: se desactivan."
            texto-confirmar="Eliminar unidad"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
