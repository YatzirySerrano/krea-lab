<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { FolderTree, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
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
import { Textarea } from '@/components/ui/textarea';
import {
    destroy,
    index,
    restaurar,
    store,
    update,
} from '@/routes/admin/catalogo/categorias';
import type { ColumnaTabla, OpcionSelector } from '@/types';
import type { CategoriaNodo } from '@/types/catalogo';

type CategoriaEliminada = {
    id: number;
    nombre: string;
    slug: string;
    padre: string | null;
    padre_eliminado: boolean;
    eliminada: string | null;
};

const props = defineProps<{
    categorias: CategoriaNodo[];
    eliminadas: CategoriaEliminada[];
}>();

const restaurando = ref<number | null>(null);

function restaurarCategoria(categoria: CategoriaEliminada): void {
    router.visit(restaurar(categoria.id), {
        preserveScroll: true,
        onStart: () => {
            restaurando.value = categoria.id;
        },
        onFinish: () => {
            restaurando.value = null;
        },
    });
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Categorías', href: index() }],
    },
});

const page = usePage();
const errorCategoria = computed(
    () => (page.props.errors as Record<string, string | undefined>).categoria,
);

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Categoría' },
    { clave: 'visible', titulo: 'Visibilidad' },
    {
        clave: 'productos',
        titulo: 'Productos',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'orden',
        titulo: 'Orden',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

const dialogoAbierto = ref(false);
const editada = ref<CategoriaNodo | null>(null);
const entradaImagen = ref<HTMLInputElement | null>(null);

const formulario = useForm({
    nombre: '',
    slug: '',
    categoria_padre_id: '',
    descripcion: '',
    orden: 0,
    visible: true,
    seo_titulo: '',
    seo_descripcion: '',
    imagen: null as File | null,
    quitar_imagen: false,
});

/**
 * La propia categoría y sus descendientes no pueden ser su padre; el servidor también lo valida.
 */
const opcionesPadre = computed<OpcionSelector[]>(() => {
    const excluidas = new Set<number>();
    const actual = editada.value;

    if (actual) {
        excluidas.add(actual.id);

        for (const categoria of props.categorias) {
            if (
                categoria.categoria_padre_id !== null &&
                excluidas.has(categoria.categoria_padre_id)
            ) {
                excluidas.add(categoria.id);
            }
        }
    }

    return props.categorias
        .filter((categoria) => !excluidas.has(categoria.id))
        .map((categoria) => ({
            valor: String(categoria.id),
            etiqueta: categoria.ruta,
        }));
});

function abrir(categoria: CategoriaNodo | null, padreId?: number): void {
    editada.value = categoria;
    formulario.clearErrors();
    formulario.nombre = categoria?.nombre ?? '';
    formulario.slug = categoria?.slug ?? '';
    formulario.categoria_padre_id = String(
        categoria?.categoria_padre_id ?? padreId ?? '',
    );
    formulario.descripcion = categoria?.descripcion ?? '';
    formulario.orden = categoria?.orden ?? 0;
    formulario.visible = categoria?.visible ?? true;
    formulario.seo_titulo = categoria?.seo_titulo ?? '';
    formulario.seo_descripcion = categoria?.seo_descripcion ?? '';
    formulario.imagen = null;
    formulario.quitar_imagen = false;
    dialogoAbierto.value = true;
}

function alSeleccionarImagen(evento: Event): void {
    const objetivo = evento.target as HTMLInputElement;
    formulario.imagen = objetivo.files?.[0] ?? null;
}

function guardar(): void {
    const categoria = editada.value;

    formulario
        .transform((datos) => ({
            ...datos,
            ...(categoria ? { _method: 'put' } : {}),
        }))
        .post(categoria ? update.url(categoria.id) : store.url(), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                dialogoAbierto.value = false;

                if (entradaImagen.value) {
                    entradaImagen.value.value = '';
                }
            },
        });
}

const porEliminar = ref<CategoriaNodo | null>(null);
const confirmacionAbierta = ref(false);
const eliminando = ref(false);

function pedirEliminacion(categoria: CategoriaNodo): void {
    porEliminar.value = categoria;
    confirmacionAbierta.value = true;
}

function eliminar(): void {
    if (!porEliminar.value) {
        return;
    }

    router.visit(destroy(porEliminar.value.id), {
        preserveScroll: true,
        onStart: () => {
            eliminando.value = true;
        },
        onFinish: () => {
            eliminando.value = false;
            confirmacionAbierta.value = false;
        },
    });
}
</script>

<template>
    <Head title="Categorías" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Categorías"
            descripcion="Árbol de categorías y subcategorías del catálogo."
        >
            <template #acciones>
                <Button type="button" size="sm" @click="abrir(null)">
                    <Plus />
                    Nueva categoría
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 py-4 md:px-6">
            <Aviso v-if="errorCategoria" tono="peligro" class="mx-4 md:mx-0">
                {{ errorCategoria }}
            </Aviso>

            <DataTable
                :columnas="columnas"
                :filas="categorias"
                etiqueta="Árbol de categorías"
            >
                <template #celda-nombre="{ fila }">
                    <div
                        class="flex min-w-0 items-center gap-2"
                        :style="{
                            paddingLeft: `${fila.profundidad * 1.25}rem`,
                        }"
                    >
                        <span
                            v-if="fila.profundidad > 0"
                            class="text-muted-foreground"
                            aria-hidden="true"
                            >└</span
                        >
                        <img
                            v-if="fila.imagen_url"
                            :src="fila.imagen_url"
                            alt=""
                            class="size-6 rounded-sm border object-cover"
                            loading="lazy"
                        />
                        <div class="min-w-0">
                            <span class="font-medium text-foreground">{{
                                fila.nombre
                            }}</span>
                            <span
                                class="block font-mono text-xs text-muted-foreground"
                                >{{ fila.slug }}</span
                            >
                        </div>
                    </div>
                </template>
                <template #celda-visible="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.visible ? 'Visible' : 'Oculta'"
                        :tono="fila.visible ? 'exito' : 'neutro'"
                    />
                </template>
                <template #celda-acciones="{ fila }">
                    <div class="flex justify-end gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7"
                            @click="abrir(null, fila.id)"
                        >
                            Subcategoría
                        </Button>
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
                            v-if="
                                fila.subcategorias === 0 && fila.productos === 0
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
                        :icono="FolderTree"
                        titulo="Aún no hay categorías"
                        descripcion="Crea la primera para organizar los productos."
                    />
                </template>
            </DataTable>

            <section
                v-if="eliminadas.length > 0"
                class="mt-6"
                aria-labelledby="titulo-eliminadas"
            >
                <h2
                    id="titulo-eliminadas"
                    class="px-4 pb-2 text-compacto font-medium md:px-0"
                >
                    Categorías eliminadas
                </h2>
                <ul
                    class="divide-y divide-border border-y border-border bg-surface text-compacto"
                >
                    <li
                        v-for="categoria in eliminadas"
                        :key="categoria.id"
                        class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"
                    >
                        <div class="min-w-0">
                            <span class="font-medium">{{
                                categoria.nombre
                            }}</span>
                            <span
                                class="ml-2 font-mono text-xs text-muted-foreground"
                                >{{ categoria.slug }}</span
                            >
                            <span
                                v-if="categoria.padre"
                                class="block text-xs text-muted-foreground"
                                >Dentro de {{ categoria.padre
                                }}{{
                                    categoria.padre_eliminado
                                        ? ' (también eliminada)'
                                        : ''
                                }}</span
                            >
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="text-xs text-muted-foreground">{{
                                categoria.eliminada
                            }}</span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="h-7"
                                :disabled="
                                    categoria.padre_eliminado ||
                                    restaurando !== null
                                "
                                :title="
                                    categoria.padre_eliminado
                                        ? 'Restaura primero su categoría padre'
                                        : undefined
                                "
                                @click="restaurarCategoria(categoria)"
                            >
                                <Spinner v-if="restaurando === categoria.id" />
                                Restaurar
                            </Button>
                        </div>
                    </li>
                </ul>
            </section>
        </div>

        <Dialog v-model:open="dialogoAbierto">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle class="text-base">
                        {{
                            editada
                                ? `Editar «${editada.nombre}»`
                                : 'Nueva categoría'
                        }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        El slug se genera del nombre si lo dejas vacío.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-categoria"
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
                        etiqueta="Categoría padre"
                        :error="formulario.errors.categoria_padre_id"
                        opcional
                    >
                        <CampoSelect
                            :id="id"
                            v-model="formulario.categoria_padre_id"
                            :opciones="opcionesPadre"
                            texto-vacio="Ninguna (categoría principal)"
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
                            maxlength="2000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Imagen"
                        :error="formulario.errors.imagen"
                        ayuda="JPG, PNG o WebP de hasta 5 MB."
                        opcional
                        class="sm:col-span-2"
                    >
                        <div class="flex items-center gap-3">
                            <img
                                v-if="
                                    editada?.imagen_url &&
                                    !formulario.quitar_imagen
                                "
                                :src="editada.imagen_url"
                                alt=""
                                class="size-10 rounded-sm border object-cover"
                            />
                            <input
                                :id="id"
                                ref="entradaImagen"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="block w-full text-compacto file:mr-3 file:rounded-md file:border file:border-input file:bg-transparent file:px-2.5 file:py-1 file:text-compacto file:text-foreground"
                                @change="alSeleccionarImagen"
                            />
                        </div>
                    </CampoFormulario>
                    <label
                        v-if="editada?.imagen_url"
                        class="flex items-center gap-2 text-compacto sm:col-span-2"
                    >
                        <Checkbox v-model="formulario.quitar_imagen" />
                        Quitar la imagen actual
                    </label>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Título SEO"
                        :error="formulario.errors.seo_titulo"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.seo_titulo"
                            maxlength="70"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Descripción SEO"
                        :error="formulario.errors.seo_descripcion"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.seo_descripcion"
                            rows="2"
                            maxlength="170"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <label class="flex items-center gap-2 text-compacto">
                        <Checkbox v-model="formulario.visible" />
                        Visible en la tienda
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
                        form="formulario-categoria"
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
                    ? `¿Eliminar «${porEliminar.nombre}»?`
                    : '¿Eliminar la categoría?'
            "
            descripcion="Solo se eliminan categorías sin subcategorías ni productos."
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
