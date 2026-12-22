<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Layers, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import CampoSelect from '@/components/catalogo/CampoSelect.vue';
import SelectorMedio from '@/components/contenido/admin/SelectorMedio.vue';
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
import { Textarea } from '@/components/ui/textarea';
import { destroy, index, store, update } from '@/routes/admin/contenido/lineas';
import type { ColumnaTabla, OpcionSelector } from '@/types';
import type { LineaFila, MedioSimple, OpcionId } from '@/types/contenidoAdmin';

const props = defineProps<{
    lineas: LineaFila[];
    opciones: {
        paginas: OpcionId[];
        categorias: OpcionId[];
        colecciones: OpcionId[];
        medios: MedioSimple[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Líneas de negocio', href: index() }],
    },
});

const columnas: ColumnaTabla[] = [
    { clave: 'titulo', titulo: 'Línea' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'destino', titulo: 'Destino', ocultarEnMovil: true },
    {
        clave: 'orden',
        titulo: 'Orden',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

const aOpciones = (lista: OpcionId[]): OpcionSelector[] =>
    lista.map((opcion) => ({
        valor: String(opcion.id),
        etiqueta: opcion.nombre,
    }));

const opcionesPaginas = computed(() => aOpciones(props.opciones.paginas));
const opcionesCategorias = computed(() => aOpciones(props.opciones.categorias));
const opcionesColecciones = computed(() =>
    aOpciones(props.opciones.colecciones),
);

const dialogoAbierto = ref(false);
const editada = ref<LineaFila | null>(null);

const formulario = useForm({
    titulo: '',
    slug: '',
    resumen: '',
    descripcion: '',
    archivo_medio_id: '',
    pagina_contenido_id: '',
    categoria_producto_id: '',
    coleccion_id: '',
    orden: 0,
    visible: true,
    disponible: false,
    publicada: false,
});

const texto = (valor: number | null): string =>
    valor === null ? '' : String(valor);

function abrir(linea: LineaFila | null): void {
    editada.value = linea;
    formulario.clearErrors();
    formulario.titulo = linea?.titulo ?? '';
    formulario.slug = linea?.slug ?? '';
    formulario.resumen = linea?.resumen ?? '';
    formulario.descripcion = linea?.descripcion ?? '';
    formulario.archivo_medio_id = texto(linea?.archivo_medio_id ?? null);
    formulario.pagina_contenido_id = texto(linea?.pagina_contenido_id ?? null);
    formulario.categoria_producto_id = texto(
        linea?.categoria_producto_id ?? null,
    );
    formulario.coleccion_id = texto(linea?.coleccion_id ?? null);
    formulario.orden = linea?.orden ?? 0;
    formulario.visible = linea?.visible ?? true;
    formulario.disponible = linea?.disponible ?? false;
    formulario.publicada = linea?.publicada ?? false;
    dialogoAbierto.value = true;
}

function guardar(): void {
    const linea = editada.value;
    const opciones = {
        preserveScroll: true,
        onSuccess: () => {
            dialogoAbierto.value = false;
        },
    };

    if (linea) {
        formulario.put(update.url(linea.id), opciones);
    } else {
        formulario.post(store.url(), opciones);
    }
}

const porEliminar = ref<LineaFila | null>(null);
const confirmacionAbierta = ref(false);
const eliminando = ref(false);

function pedirEliminacion(linea: LineaFila): void {
    porEliminar.value = linea;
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

function esPublica(linea: LineaFila): boolean {
    return linea.publicada && linea.visible && linea.disponible;
}
</script>

<template>
    <Head title="Líneas de negocio" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Líneas de negocio"
            descripcion="Servicios principales que aparecen en el índice de líneas del sitio."
        >
            <template #acciones>
                <Button type="button" size="sm" @click="abrir(null)">
                    <Plus />
                    Nueva línea
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 py-4 md:px-6">
            <Aviso class="mx-4 md:mx-0">
                Una línea solo se muestra en el sitio si está publicada, visible
                y disponible. Una línea no disponible puede prepararse sin
                aparecer al público.
            </Aviso>

            <DataTable
                :columnas="columnas"
                :filas="lineas"
                etiqueta="Líneas de negocio"
            >
                <template #celda-titulo="{ fila }">
                    <div class="flex min-w-0 items-center gap-2">
                        <img
                            v-if="fila.miniatura"
                            :src="fila.miniatura"
                            alt=""
                            class="size-8 rounded-sm border object-cover"
                            loading="lazy"
                        />
                        <div class="min-w-0">
                            <span class="font-medium text-foreground">{{
                                fila.titulo
                            }}</span>
                            <span
                                class="block font-mono text-xs text-muted-foreground"
                                >{{ fila.slug }}</span
                            >
                        </div>
                    </div>
                </template>
                <template #celda-estado="{ fila }">
                    <div class="flex flex-col gap-0.5">
                        <IndicadorEstado
                            :etiqueta="
                                esPublica(fila) ? 'En el sitio' : 'No pública'
                            "
                            :tono="esPublica(fila) ? 'exito' : 'neutro'"
                        />
                        <span class="text-xs text-muted-foreground">
                            {{ fila.publicada ? 'Publicada' : 'Sin publicar' }}
                            · {{ fila.visible ? 'Visible' : 'Oculta' }} ·
                            {{
                                fila.disponible ? 'Disponible' : 'No disponible'
                            }}
                        </span>
                    </div>
                </template>
                <template #celda-destino="{ fila }">
                    <span class="text-muted-foreground">{{
                        fila.destino ?? 'Sin destino'
                    }}</span>
                </template>
                <template #celda-acciones="{ fila }">
                    <div class="flex justify-end gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7"
                            @click="abrir(fila)"
                        >
                            Editar
                        </Button>
                        <Button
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
                        :icono="Layers"
                        titulo="Aún no hay líneas de negocio"
                    />
                </template>
            </DataTable>
        </div>

        <Dialog v-model:open="dialogoAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle class="text-base">
                        {{
                            editada
                                ? `Editar «${editada.titulo}»`
                                : 'Nueva línea de negocio'
                        }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        El slug se genera del título si lo dejas vacío. El
                        destino es la página de servicio publicada; si no
                        existe, la categoría o la colección.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-linea"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardar"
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
                            maxlength="120"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Slug"
                        :error="formulario.errors.slug"
                        opcional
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
                        etiqueta="Resumen"
                        :error="formulario.errors.resumen"
                        requerido
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.resumen"
                            rows="2"
                            maxlength="300"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Descripción"
                        :error="formulario.errors.descripcion"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.descripcion"
                            rows="3"
                            maxlength="3000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Imagen o video"
                        :error="formulario.errors.archivo_medio_id"
                        opcional
                        class="sm:col-span-2"
                    >
                        <SelectorMedio
                            :id="id"
                            v-model="formulario.archivo_medio_id"
                            :medios="opciones.medios"
                            :invalido="invalido"
                            :described-by="describedBy"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Página de servicio"
                        :error="formulario.errors.pagina_contenido_id"
                        opcional
                        class="sm:col-span-2"
                    >
                        <CampoSelect
                            :id="id"
                            v-model="formulario.pagina_contenido_id"
                            :opciones="opcionesPaginas"
                            texto-vacio="Ninguna"
                            :invalido="invalido"
                            :described-by="describedBy"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Categoría del catálogo"
                        :error="formulario.errors.categoria_producto_id"
                        opcional
                    >
                        <CampoSelect
                            :id="id"
                            v-model="formulario.categoria_producto_id"
                            :opciones="opcionesCategorias"
                            texto-vacio="Ninguna"
                            :invalido="invalido"
                            :described-by="describedBy"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Colección del catálogo"
                        :error="formulario.errors.coleccion_id"
                        opcional
                    >
                        <CampoSelect
                            :id="id"
                            v-model="formulario.coleccion_id"
                            :opciones="opcionesColecciones"
                            texto-vacio="Ninguna"
                            :invalido="invalido"
                            :described-by="describedBy"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Orden"
                        :error="formulario.errors.orden"
                    >
                        <Input
                            :id="id"
                            v-model.number="formulario.orden"
                            type="number"
                            min="0"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 max-w-28 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                    <div class="flex flex-col gap-2 sm:col-span-2">
                        <label class="flex items-center gap-2 text-compacto">
                            <Checkbox v-model="formulario.publicada" />
                            Publicada
                        </label>
                        <label class="flex items-center gap-2 text-compacto">
                            <Checkbox v-model="formulario.visible" />
                            Visible
                        </label>
                        <label class="flex items-center gap-2 text-compacto">
                            <Checkbox v-model="formulario.disponible" />
                            Disponible (se ofrece actualmente)
                        </label>
                    </div>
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
                        form="formulario-linea"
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
            v-model:open="confirmacionAbierta"
            :titulo="
                porEliminar
                    ? `¿Eliminar «${porEliminar.titulo}»?`
                    : '¿Eliminar la línea?'
            "
            descripcion="Desaparece del índice de líneas del sitio."
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
