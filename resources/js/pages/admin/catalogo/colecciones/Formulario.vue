<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Trash2, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import CampoSelect from '@/components/catalogo/CampoSelect.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    create,
    destroy,
    edit,
    index,
    productos as rutaProductos,
    store,
    update,
} from '@/routes/admin/catalogo/colecciones';
import type { BreadcrumbItem, OpcionSelector } from '@/types';
import type { ColeccionDetalle, ProductoColeccion } from '@/types/catalogo';

const props = defineProps<{
    coleccion: ColeccionDetalle | null;
    productosDisponibles: ProductoColeccion[];
}>();

defineOptions({
    layout: (paginaProps: {
        coleccion?: { id: number; nombre: string } | null;
    }) => ({
        breadcrumbs: [
            { title: 'Colecciones', href: index() },
            paginaProps.coleccion
                ? {
                      title: paginaProps.coleccion.nombre,
                      href: edit(paginaProps.coleccion.id),
                  }
                : { title: 'Nueva colección', href: create() },
        ] satisfies BreadcrumbItem[],
    }),
});

const titulo = computed(() => props.coleccion?.nombre ?? 'Nueva colección');
const entradaImagen = ref<HTMLInputElement | null>(null);

const formulario = useForm({
    nombre: props.coleccion?.nombre ?? '',
    slug: props.coleccion?.slug ?? '',
    descripcion: props.coleccion?.descripcion ?? '',
    orden: props.coleccion?.orden ?? 0,
    visible: props.coleccion?.visible ?? true,
    destacada: props.coleccion?.destacada ?? false,
    seo_titulo: props.coleccion?.seo_titulo ?? '',
    seo_descripcion: props.coleccion?.seo_descripcion ?? '',
    imagen: null as File | null,
    quitar_imagen: false,
});

function alSeleccionarImagen(evento: Event): void {
    const objetivo = evento.target as HTMLInputElement;
    formulario.imagen = objetivo.files?.[0] ?? null;
}

function guardar(): void {
    const coleccion = props.coleccion;

    formulario
        .transform((datos) => ({
            ...datos,
            ...(coleccion ? { _method: 'put' } : {}),
        }))
        .post(coleccion ? update.url(coleccion.id) : store.url(), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                formulario.imagen = null;
                formulario.quitar_imagen = false;

                if (entradaImagen.value) {
                    entradaImagen.value.value = '';
                }
            },
        });
}

/* Productos de la colección */
const lista = ref<ProductoColeccion[]>([...(props.coleccion?.productos ?? [])]);
const productoPorAgregar = ref('');
const formularioProductos = useForm({ productos: [] as number[] });

const opcionesAgregar = computed<OpcionSelector[]>(() => {
    const presentes = new Set(lista.value.map((producto) => producto.id));

    return props.productosDisponibles
        .filter((producto) => !presentes.has(producto.id))
        .map((producto) => ({
            valor: String(producto.id),
            etiqueta: `${producto.nombre} (${producto.estado})`,
        }));
});

const hayCambiosProductos = computed(
    () =>
        lista.value.map((producto) => producto.id).join(',') !==
        (props.coleccion?.productos ?? [])
            .map((producto) => producto.id)
            .join(','),
);

function agregarProducto(): void {
    const producto = props.productosDisponibles.find(
        (candidato) => String(candidato.id) === productoPorAgregar.value,
    );

    if (producto) {
        lista.value = [...lista.value, producto];
        productoPorAgregar.value = '';
    }
}

function mover(indice: number, desplazamiento: -1 | 1): void {
    const destino = indice + desplazamiento;
    const copia = [...lista.value];
    const actual = copia[indice];
    const vecino = copia[destino];

    if (!actual || !vecino) {
        return;
    }

    copia[indice] = vecino;
    copia[destino] = actual;
    lista.value = copia;
}

function quitar(indice: number): void {
    lista.value = lista.value.filter((_, i) => i !== indice);
}

function guardarProductos(): void {
    if (!props.coleccion) {
        return;
    }

    formularioProductos
        .transform(() => ({
            productos: lista.value.map((producto) => producto.id),
        }))
        .submit(rutaProductos(props.coleccion.id), { preserveScroll: true });
}

const confirmacionAbierta = ref(false);
const eliminando = ref(false);

function eliminar(): void {
    if (!props.coleccion) {
        return;
    }

    router.visit(destroy(props.coleccion.id), {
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
    <Head :title="titulo" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="titulo"
            descripcion="Datos, imagen, SEO y productos de la colección."
        >
            <template v-if="coleccion" #acciones>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    class="text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                    @click="confirmacionAbierta = true"
                >
                    <Trash2 />
                    Eliminar
                </Button>
            </template>
        </PageHeader>

        <div class="flex max-w-4xl flex-col gap-6 px-4 py-6 md:px-6">
            <form
                class="flex flex-col gap-4"
                novalidate
                @submit.prevent="guardar"
            >
                <section
                    class="rounded-md border bg-surface"
                    aria-labelledby="titulo-datos"
                >
                    <div class="border-b px-4 py-2.5">
                        <h2 id="titulo-datos" class="text-compacto font-medium">
                            Datos de la colección
                        </h2>
                    </div>
                    <div class="grid gap-4 p-4 sm:grid-cols-2">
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
                            ayuda="Vacío para generarlo del nombre."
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
                                        coleccion?.imagen_url &&
                                        !formulario.quitar_imagen
                                    "
                                    :src="coleccion.imagen_url"
                                    alt=""
                                    class="size-12 rounded-sm border object-cover"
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
                            v-if="coleccion?.imagen_url"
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
                        <div
                            class="flex flex-wrap gap-x-6 gap-y-2 sm:col-span-2"
                        >
                            <label
                                class="flex items-center gap-2 text-compacto"
                            >
                                <Checkbox v-model="formulario.visible" />
                                Visible en la tienda
                            </label>
                            <label
                                class="flex items-center gap-2 text-compacto"
                            >
                                <Checkbox v-model="formulario.destacada" />
                                Destacada
                            </label>
                        </div>
                    </div>
                </section>
                <div>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        {{ coleccion ? 'Guardar cambios' : 'Crear colección' }}
                    </Button>
                </div>
            </form>

            <section
                v-if="coleccion"
                class="rounded-md border bg-surface"
                aria-labelledby="titulo-productos"
            >
                <div class="border-b px-4 py-2.5">
                    <h2 id="titulo-productos" class="text-compacto font-medium">
                        Productos
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Se muestran en este orden dentro de la colección.
                    </p>
                </div>
                <div class="flex flex-col gap-3 p-4">
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <div class="flex-1">
                            <CampoSelect
                                v-model="productoPorAgregar"
                                :opciones="opcionesAgregar"
                                texto-vacio="Elige un producto para agregar"
                            />
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            :disabled="productoPorAgregar === ''"
                            @click="agregarProducto"
                        >
                            Agregar
                        </Button>
                    </div>
                    <p
                        v-if="lista.length === 0"
                        class="text-compacto text-muted-foreground"
                    >
                        La colección aún no tiene productos.
                    </p>
                    <ol v-else class="divide-y rounded-md border">
                        <li
                            v-for="(producto, indice) in lista"
                            :key="producto.id"
                            class="flex items-center gap-2 px-3 py-1.5 text-compacto"
                        >
                            <span
                                class="w-6 text-right text-xs text-muted-foreground"
                                data-numerico
                                >{{ indice + 1 }}</span
                            >
                            <span class="min-w-0 flex-1 truncate">{{
                                producto.nombre
                            }}</span>
                            <span class="text-xs text-muted-foreground">{{
                                producto.estado
                            }}</span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-7"
                                :disabled="indice === 0"
                                :aria-label="`Subir ${producto.nombre}`"
                                @click="mover(indice, -1)"
                            >
                                <ArrowUp />
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-7"
                                :disabled="indice === lista.length - 1"
                                :aria-label="`Bajar ${producto.nombre}`"
                                @click="mover(indice, 1)"
                            >
                                <ArrowDown />
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-7"
                                :aria-label="`Quitar ${producto.nombre}`"
                                @click="quitar(indice)"
                            >
                                <X />
                            </Button>
                        </li>
                    </ol>
                    <InputError
                        :message="formularioProductos.errors.productos"
                    />
                    <div>
                        <Button
                            type="button"
                            size="sm"
                            :disabled="
                                formularioProductos.processing ||
                                !hayCambiosProductos
                            "
                            @click="guardarProductos"
                        >
                            <Spinner v-if="formularioProductos.processing" />
                            Guardar productos
                        </Button>
                    </div>
                </div>
            </section>
        </div>

        <DialogoConfirmacion
            v-if="coleccion"
            v-model:open="confirmacionAbierta"
            :titulo="`¿Eliminar «${coleccion.nombre}»?`"
            descripcion="La colección deja de mostrarse. Los productos no se modifican."
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
