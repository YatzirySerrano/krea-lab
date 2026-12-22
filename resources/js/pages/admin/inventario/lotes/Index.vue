<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Tags } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import {
    esNegativo,
    formatearCantidad,
    formatearFechaCalendario,
} from '@/components/inventario/formato';
import SelectorArticulo from '@/components/inventario/SelectorArticulo.vue';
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
import { index, store, update } from '@/routes/admin/inventario/lotes';
import { show as materialShow } from '@/routes/admin/inventario/materiales';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { ArticuloResumen, LoteFila } from '@/types/inventario';

const props = defineProps<{
    lotes: Paginador<LoteFila>;
    filtros: { buscar: string; caducidad: string; con_existencia: string };
    puedeGestionar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Lotes', href: index() }],
    },
});

const opcionesCaducidad: OpcionSelector[] = [
    { valor: 'vencidos', etiqueta: 'Vencidos' },
    { valor: 'proximos', etiqueta: 'Caducan en 30 días' },
];
const opcionesExistencia: OpcionSelector[] = [
    { valor: '1', etiqueta: 'Solo con existencia' },
];

const columnas = computed<ColumnaTabla[]>(() => [
    { clave: 'codigo', titulo: 'Lote' },
    { clave: 'articulo', titulo: 'Artículo' },
    {
        clave: 'fecha_fabricacion',
        titulo: 'Fabricación',
        ocultarEnMovil: true,
    },
    { clave: 'fecha_caducidad', titulo: 'Caducidad' },
    { clave: 'existencia', titulo: 'Existencia', alineacion: 'derecha' },
    { clave: 'notas', titulo: 'Notas', ocultarEnMovil: true },
    ...(props.puedeGestionar
        ? [
              {
                  clave: 'acciones',
                  titulo: '',
                  alineacion: 'derecha' as const,
                  ancho: '1%',
              },
          ]
        : []),
]);

const formularioEdicion = useForm({
    fecha_fabricacion: '',
    fecha_caducidad: '',
    notas: '',
});
const loteEditando = ref<LoteFila | null>(null);
const dialogoEdicion = ref(false);

function abrirEdicion(lote: LoteFila): void {
    loteEditando.value = lote;
    formularioEdicion.defaults({
        fecha_fabricacion: lote.fecha_fabricacion ?? '',
        fecha_caducidad: lote.fecha_caducidad ?? '',
        notas: lote.notas ?? '',
    });
    formularioEdicion.reset();
    formularioEdicion.clearErrors();
    dialogoEdicion.value = true;
}

function guardarEdicion(): void {
    if (!loteEditando.value) {
        return;
    }

    formularioEdicion.submit(update(loteEditando.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoEdicion.value = false;
        },
    });
}

const articuloNuevo = ref<ArticuloResumen | null>(null);
const formularioNuevo = useForm({
    articulo_inventario_id: null as number | null,
    codigo: '',
    fecha_fabricacion: '',
    fecha_caducidad: '',
    notas: '',
});
const dialogoNuevo = ref(false);

function abrirNuevo(): void {
    articuloNuevo.value = null;
    formularioNuevo.reset();
    formularioNuevo.clearErrors();
    dialogoNuevo.value = true;
}

function alElegirArticulo(seleccionado: ArticuloResumen | null): void {
    articuloNuevo.value = seleccionado;
    formularioNuevo.articulo_inventario_id = seleccionado?.id ?? null;
}

const articuloSinLotes = computed(
    () => articuloNuevo.value !== null && !articuloNuevo.value.controla_lotes,
);

function guardarNuevo(): void {
    formularioNuevo.submit(store(), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoNuevo.value = false;
        },
    });
}
</script>

<template>
    <Head title="Lotes" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Lotes"
            descripcion="Lotes de los artículos que controlan lotes, con su existencia total y caducidad. Los lotes se registran al capturar entradas o aquí, por adelantado."
        >
            <template v-if="puedeGestionar" #acciones>
                <Button size="sm" @click="abrirNuevo">
                    <Plus />
                    Registrar lote
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por lote, artículo o SKU"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.caducidad"
                    :opciones="opcionesCaducidad"
                    etiqueta="Filtrar por caducidad"
                    texto-todos="Cualquier caducidad"
                    @update:model-value="(caducidad) => aplicar({ caducidad })"
                />
                <SelectorFiltro
                    :model-value="filtros.con_existencia"
                    :opciones="opcionesExistencia"
                    etiqueta="Filtrar por existencia"
                    texto-todos="Con y sin existencia"
                    @update:model-value="
                        (con_existencia) => aplicar({ con_existencia })
                    "
                />
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="lotes.data"
                etiqueta="Lotes de inventario"
            >
                <template #celda-codigo="{ fila }">
                    <span class="font-mono text-xs">{{ fila.codigo }}</span>
                </template>
                <template #celda-articulo="{ fila }">
                    <div class="min-w-0">
                        <Link
                            v-if="fila.material_id"
                            :href="materialShow(fila.material_id)"
                            class="text-foreground hover:underline"
                            >{{ fila.articulo }}</Link
                        >
                        <span v-else>{{ fila.articulo }}</span>
                        <span
                            v-if="fila.sku"
                            class="block font-mono text-xs text-muted-foreground"
                            >{{ fila.sku }}</span
                        >
                    </div>
                </template>
                <template #celda-fecha_fabricacion="{ fila }">
                    {{ formatearFechaCalendario(fila.fecha_fabricacion) }}
                </template>
                <template #celda-fecha_caducidad="{ fila }">
                    <IndicadorEstado
                        v-if="fila.vencido"
                        :etiqueta="`Vencido ${formatearFechaCalendario(fila.fecha_caducidad)}`"
                        tono="peligro"
                    />
                    <span v-else class="whitespace-nowrap">{{
                        formatearFechaCalendario(fila.fecha_caducidad)
                    }}</span>
                </template>
                <template #celda-existencia="{ fila }">
                    <span
                        :class="
                            esNegativo(fila.existencia)
                                ? 'text-danger-foreground'
                                : ''
                        "
                        >{{ formatearCantidad(fila.existencia) }}</span
                    >
                    <span
                        v-if="fila.unidad"
                        class="ml-1 text-xs text-muted-foreground"
                        >{{ fila.unidad }}</span
                    >
                </template>
                <template #celda-notas="{ fila }">
                    <span
                        class="block max-w-xs truncate"
                        :title="fila.notas ?? undefined"
                        >{{ fila.notas ?? '—' }}</span
                    >
                </template>
                <template #celda-acciones="{ fila }">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-7"
                        @click="abrirEdicion(fila)"
                    >
                        Editar
                    </Button>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Tags"
                        titulo="Sin lotes"
                        descripcion="Activa el control de lotes en un material y registra una entrada con su lote."
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="lotes" />
        </div>

        <Dialog v-model:open="dialogoEdicion">
            <DialogContent class="gap-5 sm:max-w-lg">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">
                        Lote {{ loteEditando?.codigo }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        {{ loteEditando?.articulo }}. El código del lote no se
                        modifica.
                    </DialogDescription>
                </DialogHeader>
                <form
                    id="formulario-lote-edicion"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardarEdicion"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Fabricación"
                        :error="formularioEdicion.errors.fecha_fabricacion"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioEdicion.fecha_fabricacion"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Caducidad"
                        :error="formularioEdicion.errors.fecha_caducidad"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioEdicion.fecha_caducidad"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Notas"
                        :error="formularioEdicion.errors.notas"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formularioEdicion.notas"
                            rows="2"
                            maxlength="500"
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
                        :disabled="formularioEdicion.processing"
                        @click="dialogoEdicion = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="formulario-lote-edicion"
                        size="sm"
                        :disabled="formularioEdicion.processing"
                    >
                        <Spinner v-if="formularioEdicion.processing" />
                        Guardar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="dialogoNuevo">
            <DialogContent class="gap-5 sm:max-w-lg">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">Registrar lote</DialogTitle>
                    <DialogDescription class="text-compacto">
                        Solo para artículos con control de lotes. El lote se
                        crea sin existencia; las cantidades entran con un ajuste
                        o una recepción.
                    </DialogDescription>
                </DialogHeader>
                <form
                    id="formulario-lote-nuevo"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardarNuevo"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Artículo"
                        :error="formularioNuevo.errors.articulo_inventario_id"
                        requerido
                        class="sm:col-span-2"
                    >
                        <SelectorArticulo
                            :id="id"
                            :model-value="articuloNuevo"
                            :invalido="invalido"
                            :described-by="describedBy"
                            @update:model-value="alElegirArticulo"
                        />
                    </CampoFormulario>
                    <Aviso
                        v-if="articuloSinLotes"
                        tono="advertencia"
                        class="sm:col-span-2"
                    >
                        Este artículo no controla lotes. Actívalo en la ficha
                        del material antes de registrar lotes.
                    </Aviso>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Código del lote"
                        :error="formularioNuevo.errors.codigo"
                        ayuda="Tal como viene en la etiqueta del proveedor."
                        requerido
                        class="sm:col-span-2"
                    >
                        <Input
                            :id="id"
                            v-model="formularioNuevo.codigo"
                            autocomplete="off"
                            maxlength="60"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono uppercase md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Fabricación"
                        :error="formularioNuevo.errors.fecha_fabricacion"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioNuevo.fecha_fabricacion"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Caducidad"
                        :error="formularioNuevo.errors.fecha_caducidad"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioNuevo.fecha_caducidad"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Notas"
                        :error="formularioNuevo.errors.notas"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formularioNuevo.notas"
                            rows="2"
                            maxlength="500"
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
                        :disabled="formularioNuevo.processing"
                        @click="dialogoNuevo = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="formulario-lote-nuevo"
                        size="sm"
                        :disabled="
                            formularioNuevo.processing || articuloSinLotes
                        "
                    >
                        <Spinner v-if="formularioNuevo.processing" />
                        Registrar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
