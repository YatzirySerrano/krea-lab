<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ImageOff, Images, Upload, Video } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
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
import { destroy, index, store, update } from '@/routes/admin/contenido/medios';
import type { OpcionSelector, Paginador } from '@/types';
import type { MedioFila } from '@/types/contenidoAdmin';

defineProps<{
    medios: Paginador<MedioFila>;
    filtros: { buscar: string; tipo: string };
    soportaWebp: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Medios', href: index() }],
    },
});

const page = usePage();
const errorMedio = computed(
    () => (page.props.errors as Record<string, string | undefined>).medio,
);

const tiposFiltro: OpcionSelector[] = [
    { valor: 'imagen', etiqueta: 'Imágenes' },
    { valor: 'video', etiqueta: 'Videos' },
];

const formatoNumero = new Intl.NumberFormat('es-MX', {
    maximumFractionDigits: 1,
});

function tamano(bytes: number): string {
    if (bytes >= 1024 * 1024) {
        return `${formatoNumero.format(bytes / (1024 * 1024))} MB`;
    }

    return `${formatoNumero.format(Math.ceil(bytes / 1024))} KB`;
}

/* Alta */
const dialogoSubida = ref(false);
const entradaArchivo = ref<HTMLInputElement | null>(null);
const entradaPoster = ref<HTMLInputElement | null>(null);
const formularioSubida = useForm({
    archivo: null as File | null,
    poster: null as File | null,
    texto_alternativo: '',
    es_decorativa: false,
    foco_x: 50,
    foco_y: 50,
    credito: '',
    licencia: '',
});
const esVideo = computed(
    () => formularioSubida.archivo?.type.startsWith('video/') ?? false,
);

function abrirSubida(): void {
    formularioSubida.reset();
    formularioSubida.clearErrors();
    dialogoSubida.value = true;
}

function alElegirArchivo(evento: Event): void {
    formularioSubida.archivo =
        (evento.target as HTMLInputElement).files?.[0] ?? null;

    if (!esVideo.value) {
        formularioSubida.poster = null;
    }
}

function alElegirPoster(evento: Event): void {
    formularioSubida.poster =
        (evento.target as HTMLInputElement).files?.[0] ?? null;
}

function subir(): void {
    formularioSubida
        .transform((datos) => {
            const { poster, ...resto } = datos;

            return esVideo.value && poster ? { ...resto, poster } : resto;
        })
        .post(store.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                dialogoSubida.value = false;
            },
        });
}

/* Edición de metadatos */
const editado = ref<MedioFila | null>(null);
const dialogoEdicion = ref(false);
const formularioEdicion = useForm({
    texto_alternativo: '',
    es_decorativa: false,
    foco_x: 50,
    foco_y: 50,
    credito: '',
    licencia: '',
});

function abrirEdicion(medio: MedioFila): void {
    editado.value = medio;
    formularioEdicion.clearErrors();
    formularioEdicion.texto_alternativo = medio.texto_alternativo ?? '';
    formularioEdicion.es_decorativa = medio.es_decorativa;
    formularioEdicion.foco_x = medio.foco_x;
    formularioEdicion.foco_y = medio.foco_y;
    formularioEdicion.credito = medio.credito ?? '';
    formularioEdicion.licencia = medio.licencia ?? '';
    dialogoEdicion.value = true;
}

function guardarEdicion(): void {
    if (!editado.value) {
        return;
    }

    formularioEdicion.put(update.url(editado.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoEdicion.value = false;
        },
    });
}

/* Eliminación */
const porEliminar = ref<MedioFila | null>(null);
const confirmacionAbierta = ref(false);
const eliminando = ref(false);

function pedirEliminacion(medio: MedioFila): void {
    porEliminar.value = medio;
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

function vistaPrevia(medio: MedioFila): string | null {
    return medio.tipo === 'imagen' ? medio.medio.url : medio.medio.poster;
}
</script>

<template>
    <Head title="Medios" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Biblioteca de medios"
            descripcion="Imágenes y videos para las páginas del sitio. Las imágenes se optimizan en varios anchos."
        >
            <template #acciones>
                <Button type="button" size="sm" @click="abrirSubida">
                    <Upload />
                    Subir archivo
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por nombre o texto alternativo"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.tipo"
                    :opciones="tiposFiltro"
                    etiqueta="Filtrar por tipo"
                    texto-todos="Todos los tipos"
                    @update:model-value="(tipo) => aplicar({ tipo })"
                />
            </template>
        </BarraFiltros>

        <div class="flex flex-col gap-3 px-4 pb-4 md:px-6">
            <Aviso v-if="!soportaWebp" tono="advertencia">
                El servidor no tiene soporte WebP: las imágenes se publican en
                su formato original, sin versiones optimizadas.
            </Aviso>
            <Aviso v-if="errorMedio" tono="peligro">{{ errorMedio }}</Aviso>

            <ul
                v-if="medios.data.length > 0"
                class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5"
            >
                <li
                    v-for="medio in medios.data"
                    :key="medio.id"
                    class="flex flex-col overflow-hidden rounded-md border"
                >
                    <div
                        class="flex aspect-4/3 items-center justify-center bg-muted"
                    >
                        <img
                            v-if="vistaPrevia(medio)"
                            :src="vistaPrevia(medio) ?? undefined"
                            :alt="medio.texto_alternativo ?? ''"
                            class="size-full object-cover"
                            :style="{
                                objectPosition: `${medio.foco_x}% ${medio.foco_y}%`,
                            }"
                            loading="lazy"
                        />
                        <Video
                            v-else-if="medio.tipo === 'video'"
                            class="size-8 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <ImageOff
                            v-else
                            class="size-8 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </div>
                    <div class="flex flex-1 flex-col gap-1 p-2">
                        <p
                            class="truncate text-compacto font-medium text-foreground"
                            :title="medio.nombre"
                        >
                            {{ medio.nombre }}
                        </p>
                        <p class="text-xs text-muted-foreground tabular-nums">
                            {{ medio.tipo === 'video' ? 'Video' : 'Imagen' }} ·
                            {{ tamano(medio.tamanoBytes) }}
                            <template v-if="medio.ancho && medio.alto">
                                · {{ medio.ancho }}×{{ medio.alto }}
                            </template>
                        </p>
                        <p
                            v-if="
                                !medio.es_decorativa && !medio.texto_alternativo
                            "
                            class="text-xs text-warning-foreground"
                        >
                            Sin texto alternativo
                        </p>
                        <div class="mt-auto flex justify-end gap-1 pt-1">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7"
                                @click="abrirEdicion(medio)"
                            >
                                Editar
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7 text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                                @click="pedirEliminacion(medio)"
                            >
                                Eliminar
                            </Button>
                        </div>
                    </div>
                </li>
            </ul>
            <EstadoVacio
                v-else
                :icono="Images"
                :titulo="
                    filtros.buscar || filtros.tipo
                        ? 'Ningún archivo coincide con los filtros'
                        : 'La biblioteca está vacía'
                "
            />
            <Paginacion :paginador="medios" />
        </div>

        <Dialog v-model:open="dialogoSubida">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle class="text-base">Subir archivo</DialogTitle>
                    <DialogDescription class="text-compacto">
                        Imágenes JPG, PNG o WebP de hasta 8 MB; videos MP4 o
                        WebM de hasta 50 MB.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-subida"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="subir"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Archivo"
                        :error="formularioSubida.errors.archivo"
                        requerido
                        class="sm:col-span-2"
                    >
                        <input
                            :id="id"
                            ref="entradaArchivo"
                            type="file"
                            accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="block w-full text-compacto file:mr-3 file:rounded-md file:border file:border-input file:bg-transparent file:px-2.5 file:py-1 file:text-compacto file:text-foreground"
                            @change="alElegirArchivo"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-if="esVideo"
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Póster del video"
                        :error="formularioSubida.errors.poster"
                        ayuda="Imagen que se muestra antes de reproducir."
                        opcional
                        class="sm:col-span-2"
                    >
                        <input
                            :id="id"
                            ref="entradaPoster"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="block w-full text-compacto file:mr-3 file:rounded-md file:border file:border-input file:bg-transparent file:px-2.5 file:py-1 file:text-compacto file:text-foreground"
                            @change="alElegirPoster"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Texto alternativo"
                        :error="formularioSubida.errors.texto_alternativo"
                        ayuda="Describe el contenido para lectores de pantalla."
                        :requerido="!formularioSubida.es_decorativa"
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formularioSubida.texto_alternativo"
                            rows="2"
                            maxlength="300"
                            :disabled="formularioSubida.es_decorativa"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <label
                        class="flex items-center gap-2 text-compacto sm:col-span-2"
                    >
                        <Checkbox v-model="formularioSubida.es_decorativa" />
                        Es decorativa (no aporta información)
                    </label>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Punto focal horizontal (%)"
                        :error="formularioSubida.errors.foco_x"
                    >
                        <Input
                            :id="id"
                            v-model.number="formularioSubida.foco_x"
                            type="number"
                            min="0"
                            max="100"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 max-w-28 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Punto focal vertical (%)"
                        :error="formularioSubida.errors.foco_y"
                    >
                        <Input
                            :id="id"
                            v-model.number="formularioSubida.foco_y"
                            type="number"
                            min="0"
                            max="100"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 max-w-28 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Crédito"
                        :error="formularioSubida.errors.credito"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioSubida.credito"
                            maxlength="200"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Licencia"
                        :error="formularioSubida.errors.licencia"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioSubida.licencia"
                            maxlength="200"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                </form>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="dialogoSubida = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="formulario-subida"
                        size="sm"
                        :disabled="
                            formularioSubida.processing ||
                            !formularioSubida.archivo
                        "
                    >
                        <Spinner v-if="formularioSubida.processing" />
                        Subir
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="dialogoEdicion">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle class="text-base">
                        {{
                            editado
                                ? `Editar «${editado.nombre}»`
                                : 'Editar archivo'
                        }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        El archivo no cambia; solo sus datos descriptivos.
                    </DialogDescription>
                </DialogHeader>

                <form
                    id="formulario-edicion-medio"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardarEdicion"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Texto alternativo"
                        :error="formularioEdicion.errors.texto_alternativo"
                        :requerido="!formularioEdicion.es_decorativa"
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formularioEdicion.texto_alternativo"
                            rows="2"
                            maxlength="300"
                            :disabled="formularioEdicion.es_decorativa"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <label
                        class="flex items-center gap-2 text-compacto sm:col-span-2"
                    >
                        <Checkbox v-model="formularioEdicion.es_decorativa" />
                        Es decorativa (no aporta información)
                    </label>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Punto focal horizontal (%)"
                        :error="formularioEdicion.errors.foco_x"
                    >
                        <Input
                            :id="id"
                            v-model.number="formularioEdicion.foco_x"
                            type="number"
                            min="0"
                            max="100"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 max-w-28 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Punto focal vertical (%)"
                        :error="formularioEdicion.errors.foco_y"
                    >
                        <Input
                            :id="id"
                            v-model.number="formularioEdicion.foco_y"
                            type="number"
                            min="0"
                            max="100"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 max-w-28 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Crédito"
                        :error="formularioEdicion.errors.credito"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioEdicion.credito"
                            maxlength="200"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Licencia"
                        :error="formularioEdicion.errors.licencia"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioEdicion.licencia"
                            maxlength="200"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                </form>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="dialogoEdicion = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="formulario-edicion-medio"
                        size="sm"
                        :disabled="formularioEdicion.processing"
                    >
                        <Spinner v-if="formularioEdicion.processing" />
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
                    : '¿Eliminar el archivo?'
            "
            descripcion="No se puede eliminar un archivo en uso por una página, línea, escena o SEO."
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
