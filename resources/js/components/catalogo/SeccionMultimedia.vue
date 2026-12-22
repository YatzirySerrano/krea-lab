<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ImageIcon, Star, Trash2, Upload, Video } from '@lucide/vue';
import { ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import CampoSelect from '@/components/catalogo/CampoSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import {
    destroy,
    reordenar,
    store,
    update,
} from '@/routes/admin/catalogo/productos/multimedia';
import type { OpcionSelector } from '@/types';
import type { ElementoMultimedia } from '@/types/catalogo';

const props = defineProps<{
    productoId: number;
    multimedia: ElementoMultimedia[];
    puedeEditar: boolean;
}>();

const opcionesTipo: OpcionSelector[] = [
    { valor: 'imagen', etiqueta: 'Imagen (JPG, PNG o WebP, hasta 5 MB)' },
    {
        valor: 'video_archivo',
        etiqueta: 'Video subido (MP4 o WebM, hasta 50 MB)',
    },
    { valor: 'video_url', etiqueta: 'Video de YouTube o Vimeo' },
];

const ejemploUrlVideo = 'https://www.youtube.com/watch?v=…';
const modo = ref<string>('imagen');
const entradaArchivo = ref<HTMLInputElement | null>(null);

const formulario = useForm({
    tipo: 'imagen',
    archivo: null as File | null,
    url_externa: '',
    texto_alternativo: '',
});

function alSeleccionarArchivo(evento: Event): void {
    const objetivo = evento.target as HTMLInputElement;
    formulario.archivo = objetivo.files?.[0] ?? null;
}

function subir(): void {
    formulario
        .transform((datos) => ({
            tipo: modo.value === 'imagen' ? 'imagen' : 'video',
            texto_alternativo: datos.texto_alternativo,
            ...(modo.value === 'video_url'
                ? { url_externa: datos.url_externa }
                : { archivo: datos.archivo }),
        }))
        .submit(store(props.productoId), {
            preserveScroll: true,
            forceFormData: modo.value !== 'video_url',
            onSuccess: () => {
                formulario.reset();

                if (entradaArchivo.value) {
                    entradaArchivo.value.value = '';
                }
            },
        });
}

const textos = ref<Record<number, string>>({});

function textoDe(elemento: ElementoMultimedia): string {
    return textos.value[elemento.id] ?? elemento.texto_alternativo ?? '';
}

function guardarElemento(
    elemento: ElementoMultimedia,
    cambios: { es_principal?: boolean; orden?: number } = {},
): void {
    router.visit(
        update({ producto: props.productoId, multimedia: elemento.id }),
        {
            data: {
                texto_alternativo: textoDe(elemento),
                orden: cambios.orden ?? elemento.orden,
                es_principal: cambios.es_principal ?? elemento.es_principal,
            },
            preserveScroll: true,
            onSuccess: () => {
                delete textos.value[elemento.id];
            },
        },
    );
}

function mover(indice: number, desplazamiento: -1 | 1): void {
    const destino = indice + desplazamiento;

    if (destino < 0 || destino >= props.multimedia.length) {
        return;
    }

    const ids = props.multimedia.map((elemento) => elemento.id);
    [ids[indice], ids[destino]] = [ids[destino]!, ids[indice]!];

    router.visit(reordenar({ producto: props.productoId }), {
        data: { ids },
        preserveScroll: true,
    });
}

const porEliminar = ref<ElementoMultimedia | null>(null);
const dialogoAbierto = ref(false);
const eliminando = ref(false);

function pedirEliminacion(elemento: ElementoMultimedia): void {
    porEliminar.value = elemento;
    dialogoAbierto.value = true;
}

function eliminar(): void {
    if (!porEliminar.value) {
        return;
    }

    router.visit(
        destroy({
            producto: props.productoId,
            multimedia: porEliminar.value.id,
        }),
        {
            preserveScroll: true,
            onStart: () => {
                eliminando.value = true;
            },
            onFinish: () => {
                eliminando.value = false;
                dialogoAbierto.value = false;
            },
        },
    );
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <section
            v-if="puedeEditar"
            class="rounded-md border bg-surface"
            aria-labelledby="titulo-subir"
        >
            <div class="border-b px-4 py-2.5">
                <h2 id="titulo-subir" class="text-compacto font-medium">
                    Agregar multimedia
                </h2>
            </div>
            <form
                class="grid gap-4 p-4 sm:grid-cols-2"
                novalidate
                @submit.prevent="subir"
            >
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Tipo"
                    :error="formulario.errors.tipo"
                >
                    <CampoSelect
                        :id="id"
                        v-model="modo"
                        :opciones="opcionesTipo"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-if="modo === 'video_url'"
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Enlace del video"
                    :error="formulario.errors.url_externa"
                    ayuda="Solo enlaces https de YouTube o Vimeo."
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.url_externa"
                        type="url"
                        :placeholder="ejemploUrlVideo"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="h-8 md:text-compacto"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-if="modo !== 'video_url'"
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Archivo"
                    :error="formulario.errors.archivo"
                    requerido
                >
                    <input
                        :id="id"
                        ref="entradaArchivo"
                        type="file"
                        :accept="
                            modo === 'imagen'
                                ? 'image/jpeg,image/png,image/webp'
                                : 'video/mp4,video/webm'
                        "
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="block w-full text-compacto file:mr-3 file:rounded-md file:border file:border-input file:bg-transparent file:px-2.5 file:py-1 file:text-compacto file:text-foreground"
                        @change="alSeleccionarArchivo"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Texto alternativo"
                    :error="formulario.errors.texto_alternativo"
                    ayuda="Describe la imagen para lectores de pantalla y buscadores."
                    opcional
                    class="sm:col-span-2"
                >
                    <Input
                        :id="id"
                        v-model="formulario.texto_alternativo"
                        maxlength="200"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="h-8 md:text-compacto"
                    />
                </CampoFormulario>
                <div class="flex items-center gap-3 sm:col-span-2">
                    <Button
                        type="submit"
                        size="sm"
                        variant="outline"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        <Upload v-else />
                        Agregar
                    </Button>
                    <span
                        v-if="formulario.progress"
                        class="text-xs text-muted-foreground"
                        data-numerico
                        >{{ formulario.progress.percentage }} %</span
                    >
                </div>
            </form>
        </section>

        <section
            class="rounded-md border bg-surface"
            aria-labelledby="titulo-galeria"
        >
            <div class="border-b px-4 py-2.5">
                <h2 id="titulo-galeria" class="text-compacto font-medium">
                    Galería
                </h2>
                <p class="text-xs text-muted-foreground">
                    La imagen principal es la que se muestra en listados.
                </p>
            </div>
            <EstadoVacio
                v-if="multimedia.length === 0"
                :icono="ImageIcon"
                titulo="Sin imágenes ni videos"
            />
            <ul v-else class="divide-y">
                <li
                    v-for="(elemento, indice) in multimedia"
                    :key="elemento.id"
                    class="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center"
                >
                    <div
                        class="flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-md border bg-surface-sunken"
                    >
                        <img
                            v-if="elemento.tipo === 'imagen' && elemento.url"
                            :src="elemento.url"
                            :alt="elemento.texto_alternativo ?? ''"
                            class="size-full object-cover"
                            loading="lazy"
                        />
                        <Video
                            v-else
                            class="size-6 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </div>
                    <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                        <div
                            class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                        >
                            <span>{{
                                elemento.tipo === 'imagen'
                                    ? 'Imagen'
                                    : elemento.es_externo
                                      ? 'Video externo'
                                      : 'Video'
                            }}</span>
                            <span
                                v-if="elemento.es_principal"
                                class="inline-flex items-center gap-1 text-foreground"
                                ><Star class="size-3" aria-hidden="true" />
                                Principal</span
                            >
                            <a
                                v-if="elemento.url"
                                :href="elemento.url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="truncate underline-offset-2 hover:underline"
                                >Abrir</a
                            >
                        </div>
                        <Input
                            :model-value="textoDe(elemento)"
                            maxlength="200"
                            placeholder="Texto alternativo"
                            :aria-label="`Texto alternativo del elemento ${indice + 1}`"
                            :disabled="!puedeEditar"
                            class="h-8 md:text-compacto"
                            @update:model-value="
                                (valor) => (textos[elemento.id] = String(valor))
                            "
                        />
                    </div>
                    <div
                        v-if="puedeEditar"
                        class="flex flex-wrap items-center gap-1"
                    >
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7"
                            :disabled="indice === 0"
                            :aria-label="`Subir elemento ${indice + 1}`"
                            @click="mover(indice, -1)"
                        >
                            Subir
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7"
                            :disabled="indice === multimedia.length - 1"
                            :aria-label="`Bajar elemento ${indice + 1}`"
                            @click="mover(indice, 1)"
                        >
                            Bajar
                        </Button>
                        <Button
                            v-if="
                                elemento.tipo === 'imagen' &&
                                !elemento.es_principal
                            "
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7"
                            @click="
                                guardarElemento(elemento, {
                                    es_principal: true,
                                })
                            "
                        >
                            Hacer principal
                        </Button>
                        <Button
                            v-if="textos[elemento.id] !== undefined"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="h-7"
                            @click="guardarElemento(elemento)"
                        >
                            Guardar texto
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7 text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                            :aria-label="`Eliminar elemento ${indice + 1}`"
                            @click="pedirEliminacion(elemento)"
                        >
                            <Trash2 />
                        </Button>
                    </div>
                </li>
            </ul>
        </section>

        <DialogoConfirmacion
            v-model:open="dialogoAbierto"
            titulo="¿Eliminar este elemento?"
            descripcion="El archivo se borra del almacenamiento y no se puede recuperar."
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
