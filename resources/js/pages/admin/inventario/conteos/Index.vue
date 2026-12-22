<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ClipboardList, Plus } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { tonoEstadoConteo } from '@/components/inventario/conteos';
import { ubicacionesDe } from '@/components/inventario/ubicacionesYLotes';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { index, show, store } from '@/routes/admin/inventario/conteos';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type {
    ConteoFila,
    OpcionSelectorAlmacen,
    UbicacionesPorAlmacen,
} from '@/types/inventario';

const props = defineProps<{
    conteos: Paginador<ConteoFila>;
    filtros: { estado: string; almacen: string };
    estados: OpcionSelector[];
    almacenes: OpcionSelectorAlmacen[];
    ubicaciones: UbicacionesPorAlmacen;
    puedeGestionar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Conteos físicos', href: index() }],
    },
});

const opcionesAlmacen = computed<OpcionSelector[]>(() =>
    props.almacenes.map(({ valor, etiqueta }) => ({ valor, etiqueta })),
);

function filtrar(cambios: Partial<{ estado: string; almacen: string }>): void {
    const consulta = { ...props.filtros, ...cambios };

    router.get(
        index.url(),
        Object.fromEntries(
            Object.entries(consulta).filter(([, valor]) => valor !== ''),
        ),
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const columnas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'almacen', titulo: 'Almacén / ubicación' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'avance', titulo: 'Contadas', alineacion: 'derecha' },
    { clave: 'creado', titulo: 'Creado', ocultarEnMovil: true },
    { clave: 'cerrado', titulo: 'Cerrado', ocultarEnMovil: true },
];

const formulario = useForm({
    almacen_id:
        props.almacenes.find((almacen) => almacen.es_predeterminado)?.valor ??
        props.almacenes[0]?.valor ??
        '',
    ubicacion_almacen_id: '',
    notas: '',
});
const dialogoNuevo = ref(false);

const opcionesUbicacion = computed<OpcionSelector[]>(() =>
    ubicacionesDe(props.ubicaciones, formulario.almacen_id),
);

watch(
    () => formulario.almacen_id,
    () => {
        formulario.ubicacion_almacen_id = '';
    },
);

function abrirNuevo(): void {
    formulario.clearErrors();
    dialogoNuevo.value = true;
}

function crear(): void {
    formulario.submit(store(), {
        onSuccess: () => {
            dialogoNuevo.value = false;
            formulario.reset();
        },
    });
}
</script>

<template>
    <Head title="Conteos físicos" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Conteos físicos"
            descripcion="Conteo de existencias por almacén o ubicación. Al iniciarlo se congela la existencia teórica; al cerrarlo, cada diferencia genera un ajuste de inventario."
        >
            <template v-if="puedeGestionar" #acciones>
                <Button
                    size="sm"
                    :disabled="almacenes.length === 0"
                    @click="abrirNuevo"
                >
                    <Plus />
                    Nuevo conteo
                </Button>
            </template>
        </PageHeader>

        <div
            class="flex flex-wrap items-center gap-2 px-4 py-3 md:px-6"
            role="search"
            aria-label="Filtros de conteos"
        >
            <SelectorFiltro
                :model-value="filtros.estado"
                :opciones="estados"
                etiqueta="Filtrar por estado"
                texto-todos="Todos los estados"
                @update:model-value="(estado) => filtrar({ estado })"
            />
            <SelectorFiltro
                :model-value="filtros.almacen"
                :opciones="opcionesAlmacen"
                etiqueta="Filtrar por almacén"
                texto-todos="Todos los almacenes"
                @update:model-value="(almacen) => filtrar({ almacen })"
            />
        </div>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="conteos.data"
                etiqueta="Conteos físicos"
            >
                <template #celda-folio="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="font-mono text-xs font-medium hover:underline"
                        >{{ fila.folio }}</Link
                    >
                </template>
                <template #celda-almacen="{ fila }">
                    {{ fila.almacen }}
                    <span class="block text-xs text-muted-foreground">{{
                        fila.ubicacion ?? 'Todo el almacén'
                    }}</span>
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonoEstadoConteo(fila.estado)"
                    />
                </template>
                <template #celda-avance="{ fila }">
                    <span class="tabular-nums"
                        >{{ fila.lineas_contadas }} / {{ fila.lineas }}</span
                    >
                </template>
                <template #celda-creado="{ fila }">
                    <span class="whitespace-nowrap">{{ fila.creado }}</span>
                    <span
                        v-if="fila.creador"
                        class="block text-xs text-muted-foreground"
                        >{{ fila.creador }}</span
                    >
                </template>
                <template #celda-cerrado="{ fila }">
                    <span class="whitespace-nowrap">{{
                        fila.cerrado ?? '—'
                    }}</span>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="ClipboardList"
                        titulo="Sin conteos físicos"
                        descripcion="Crea un conteo para comparar las existencias del sistema con lo que hay en el almacén."
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="conteos" />
        </div>

        <Dialog v-model:open="dialogoNuevo">
            <DialogContent class="gap-5 sm:max-w-lg">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">Nuevo conteo</DialogTitle>
                    <DialogDescription class="text-compacto">
                        Se crea en borrador. Las existencias teóricas se
                        congelan al iniciarlo, no ahora.
                    </DialogDescription>
                </DialogHeader>
                <form
                    id="formulario-conteo"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="crear"
                >
                    <Aviso
                        v-if="almacenes.length === 0"
                        tono="advertencia"
                        class="sm:col-span-2"
                    >
                        No hay almacenes activos.
                    </Aviso>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Almacén"
                        :error="formulario.errors.almacen_id"
                        requerido
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="formulario.almacen_id"
                            :opciones="opcionesAlmacen"
                            etiqueta="Almacén"
                            texto-todos="Selecciona…"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Ubicación"
                        :error="formulario.errors.ubicacion_almacen_id"
                        :ayuda="
                            opcionesUbicacion.length === 0
                                ? 'El almacén no tiene ubicaciones internas.'
                                : 'Vacío para contar todo el almacén.'
                        "
                        opcional
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="formulario.ubicacion_almacen_id"
                            :opciones="opcionesUbicacion"
                            etiqueta="Ubicación"
                            texto-todos="Todo el almacén"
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
                            maxlength="2000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                </form>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="formulario.processing"
                        @click="dialogoNuevo = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="formulario-conteo"
                        size="sm"
                        :disabled="
                            formulario.processing || almacenes.length === 0
                        "
                    >
                        <Spinner v-if="formulario.processing" />
                        Crear conteo
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
