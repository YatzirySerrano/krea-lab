<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { FileText, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import CampoSelect from '@/components/catalogo/CampoSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { destroy, edit, index, store } from '@/routes/admin/contenido/paginas';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { PaginaFila } from '@/types/contenidoAdmin';

defineProps<{
    paginas: Paginador<PaginaFila>;
    filtros: { buscar: string; tipo: string };
    tipos: OpcionSelector[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Páginas', href: index() }],
    },
});

const page = usePage();
const puedeEditar = computed(() =>
    (page.props.auth as { permisos: string[] }).permisos.includes(
        'contenido.paginas.editar',
    ),
);
const errorPagina = computed(
    () => (page.props.errors as Record<string, string | undefined>).pagina,
);

const opcionesTipoFiltro: OpcionSelector[] = [
    { valor: 'inicio', etiqueta: 'Inicio' },
    { valor: 'servicio', etiqueta: 'Servicio' },
    { valor: 'institucional', etiqueta: 'Institucional' },
    { valor: 'legal', etiqueta: 'Legal' },
];

const columnas: ColumnaTabla[] = [
    { clave: 'titulo', titulo: 'Página' },
    { clave: 'tipo', titulo: 'Tipo', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    {
        clave: 'secciones',
        titulo: 'Secciones',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'actualizadaEn', titulo: 'Actualizada', ocultarEnMovil: true },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

const dialogoAbierto = ref(false);
const formulario = useForm({
    titulo: '',
    slug: '',
    tipo: 'institucional',
    requiere_aprobacion_legal: false,
});

function abrir(): void {
    formulario.reset();
    formulario.clearErrors();
    dialogoAbierto.value = true;
}

function crear(): void {
    formulario.post(store.url(), {
        onSuccess: () => {
            dialogoAbierto.value = false;
        },
    });
}

const porEliminar = ref<PaginaFila | null>(null);
const confirmacionAbierta = ref(false);
const eliminando = ref(false);

function pedirEliminacion(pagina: PaginaFila): void {
    porEliminar.value = pagina;
    confirmacionAbierta.value = true;
}

function eliminar(): void {
    if (!porEliminar.value) {
        return;
    }

    router.visit(destroy(porEliminar.value.id), {
        preserveScroll: true,
        onStart: () => (eliminando.value = true),
        onFinish: () => {
            eliminando.value = false;
            confirmacionAbierta.value = false;
        },
    });
}
</script>

<template>
    <Head title="Páginas" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Páginas"
            descripcion="Inicio, servicios, páginas institucionales y legales del sitio."
        >
            <template #acciones>
                <Button
                    v-if="puedeEditar"
                    type="button"
                    size="sm"
                    @click="abrir"
                >
                    <Plus />
                    Nueva página
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por título o slug"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.tipo"
                    :opciones="opcionesTipoFiltro"
                    etiqueta="Filtrar por tipo"
                    texto-todos="Todos los tipos"
                    @update:model-value="(tipo) => aplicar({ tipo })"
                />
            </template>
        </BarraFiltros>

        <div class="flex flex-col gap-3 pb-4 md:px-6">
            <Aviso v-if="errorPagina" tono="peligro" class="mx-4 md:mx-0">
                {{ errorPagina }}
            </Aviso>

            <DataTable
                :columnas="columnas"
                :filas="paginas.data"
                etiqueta="Listado de páginas"
            >
                <template #celda-titulo="{ fila }">
                    <Link
                        :href="edit(fila.id)"
                        class="font-medium text-foreground hover:underline"
                        >{{ fila.titulo }}</Link
                    >
                    <span class="block font-mono text-xs text-muted-foreground"
                        >/{{ fila.slug }}</span
                    >
                </template>
                <template #celda-tipo="{ fila }">
                    {{ fila.tipoEtiqueta }}
                </template>
                <template #celda-estado="{ fila }">
                    <div class="flex flex-col gap-0.5">
                        <IndicadorEstado
                            :etiqueta="
                                fila.publicada ? 'Publicada' : 'Borrador'
                            "
                            :tono="fila.publicada ? 'exito' : 'neutro'"
                        />
                        <IndicadorEstado
                            v-if="fila.pendienteAprobacion"
                            etiqueta="Pendiente de aprobación"
                            tono="advertencia"
                        />
                        <IndicadorEstado
                            v-if="fila.publicada && fila.cambiosSinPublicar"
                            etiqueta="Cambios sin publicar"
                            tono="info"
                        />
                    </div>
                </template>
                <template #celda-actualizadaEn="{ fila }">
                    <span class="text-xs text-muted-foreground tabular-nums">{{
                        fila.actualizadaEn
                    }}</span>
                </template>
                <template #celda-acciones="{ fila }">
                    <div class="flex justify-end gap-1">
                        <Button as-child variant="ghost" size="sm" class="h-7">
                            <Link :href="edit(fila.id)">Editar</Link>
                        </Button>
                        <Button
                            v-if="
                                puedeEditar &&
                                !fila.publicada &&
                                fila.tipo !== 'inicio'
                            "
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
                        :icono="FileText"
                        :titulo="
                            filtros.buscar || filtros.tipo
                                ? 'Ninguna página coincide con los filtros'
                                : 'Aún no hay páginas'
                        "
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="paginas" />
        </div>

        <Dialog v-model:open="dialogoAbierto">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle class="text-base">Nueva página</DialogTitle>
                    <DialogDescription class="text-compacto">
                        Se crea en borrador; agrega sus secciones y publícala
                        cuando esté lista.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-pagina"
                    class="grid gap-4"
                    novalidate
                    @submit.prevent="crear"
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
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Identificador (slug)"
                        :error="formulario.errors.slug"
                        ayuda="Minúsculas, números y guiones; forma parte de la dirección pública."
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.slug"
                            maxlength="140"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Tipo"
                        :error="formulario.errors.tipo"
                        requerido
                    >
                        <CampoSelect
                            :id="id"
                            v-model="formulario.tipo"
                            :opciones="tipos"
                            :invalido="invalido"
                            :described-by="describedBy"
                        />
                    </CampoFormulario>
                    <label class="flex items-center gap-2 text-compacto">
                        <Checkbox
                            v-model="formulario.requiere_aprobacion_legal"
                            :disabled="formulario.tipo === 'legal'"
                        />
                        Requiere aprobación legal (siempre en páginas legales)
                    </label>
                </form>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="dialogoAbierto = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="formulario-pagina"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        Crear
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <DialogoConfirmacion
            v-model:open="confirmacionAbierta"
            :titulo="
                porEliminar
                    ? `¿Eliminar «${porEliminar.titulo}»?`
                    : '¿Eliminar la página?'
            "
            descripcion="Solo se eliminan páginas que nunca se publicaron."
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
