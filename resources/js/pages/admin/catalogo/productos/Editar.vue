<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Archive, Copy, Eye, EyeOff } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import CampoSelect from '@/components/catalogo/CampoSelect.vue';
import { tonoEstadoProducto } from '@/components/catalogo/importes';
import SeccionMultimedia from '@/components/catalogo/SeccionMultimedia.vue';
import SeccionPaquete from '@/components/catalogo/SeccionPaquete.vue';
import SeccionPersonalizacion from '@/components/catalogo/SeccionPersonalizacion.vue';
import SeccionVariantes from '@/components/catalogo/SeccionVariantes.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import {
    archivar,
    colecciones as rutaColecciones,
    despublicar,
    duplicar,
    edit,
    index,
    publicar,
    update,
} from '@/routes/admin/catalogo/productos';
import type { BreadcrumbItem, OpcionSelector } from '@/types';
import type {
    AtributoProducto,
    CatalogosProducto,
    DisponibilidadPaquete,
    ElementoMultimedia,
    OpcionPersonalizacion,
    PermisosProducto,
    ProductoDetalle,
    RegistroHistorialPrecio,
    Variante,
} from '@/types/catalogo';

const props = defineProps<{
    producto: ProductoDetalle;
    variantes: Variante[];
    historialPrecios: RegistroHistorialPrecio[];
    multimedia: ElementoMultimedia[];
    opcionesPersonalizacion: OpcionPersonalizacion[];
    atributosProducto: AtributoProducto[];
    catalogos: CatalogosProducto;
    permisos: PermisosProducto;
    paquete: DisponibilidadPaquete | null;
}>();

defineOptions({
    layout: (paginaProps: { producto: { id: number; nombre: string } }) => ({
        breadcrumbs: [
            { title: 'Productos', href: index() },
            {
                title: paginaProps.producto.nombre,
                href: edit(paginaProps.producto.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

const page = usePage();
const errorEstado = computed(
    () => (page.props.errors as Record<string, string | undefined>).estado,
);

const soloLectura = computed(() => !props.permisos.editar);

const opcionesCategoria = computed<OpcionSelector[]>(() =>
    props.catalogos.categorias.map((categoria) => ({
        valor: String(categoria.id),
        etiqueta: categoria.ruta,
    })),
);
const opcionesImpuesto = computed<OpcionSelector[]>(() =>
    props.catalogos.impuestos.map((impuesto) => ({
        valor: String(impuesto.id),
        etiqueta: impuesto.nombre,
    })),
);

function valoresIniciales() {
    return {
        nombre: props.producto.nombre,
        slug: props.producto.slug,
        tipo: props.producto.tipo,
        categoria_producto_id: props.producto.categoria_producto_id
            ? String(props.producto.categoria_producto_id)
            : '',
        impuesto_id: props.producto.impuesto_id
            ? String(props.producto.impuesto_id)
            : '',
        precio_incluye_impuestos: props.producto.precio_incluye_impuestos,
        descripcion_corta: props.producto.descripcion_corta ?? '',
        descripcion: props.producto.descripcion ?? '',
        instrucciones_cuidado: props.producto.instrucciones_cuidado ?? '',
        condiciones_envio: props.producto.condiciones_envio ?? '',
        dias_fabricacion:
            props.producto.dias_fabricacion === null
                ? ''
                : String(props.producto.dias_fabricacion),
        requiere_aprobacion_diseno: props.producto.requiere_aprobacion_diseno,
        destacado: props.producto.destacado,
        orden: props.producto.orden,
        seo_titulo: props.producto.seo_titulo ?? '',
        seo_descripcion: props.producto.seo_descripcion ?? '',
    };
}

const formulario = useForm(valoresIniciales());

function guardar(): void {
    formulario.submit(update(props.producto.id), {
        preserveScroll: true,
        onSuccess: () => {
            formulario.defaults(valoresIniciales());
        },
    });
}

/* Colecciones */
const formularioColecciones = useForm({
    colecciones: [...props.producto.colecciones],
});

function alternarColeccion(
    id: number,
    marcado: boolean | 'indeterminate',
): void {
    formularioColecciones.colecciones =
        marcado === true
            ? [...formularioColecciones.colecciones, id]
            : formularioColecciones.colecciones.filter(
                  (actual) => actual !== id,
              );
}

function guardarColecciones(): void {
    formularioColecciones.submit(rutaColecciones(props.producto.id), {
        preserveScroll: true,
        onSuccess: () => {
            formularioColecciones.defaults({
                colecciones: [...formularioColecciones.colecciones],
            });
        },
    });
}

/* Ciclo de vida */
type AccionEstado = 'publicar' | 'despublicar' | 'archivar' | 'duplicar';

const accionPendiente = ref<AccionEstado | null>(null);
const confirmacionAbierta = ref(false);
const procesandoAccion = ref(false);

const textosAccion: Record<
    AccionEstado,
    { titulo: string; descripcion: string; confirmar: string }
> = {
    publicar: {
        titulo: '¿Publicar el producto?',
        descripcion:
            'Quedará visible en la tienda. Necesita al menos una variante activa con precio.',
        confirmar: 'Publicar',
    },
    despublicar: {
        titulo: '¿Despublicar el producto?',
        descripcion: 'Volverá a borrador y dejará de mostrarse en la tienda.',
        confirmar: 'Despublicar',
    },
    archivar: {
        titulo: '¿Archivar el producto?',
        descripcion:
            'Se retira del catálogo activo. Puedes volver a publicarlo después.',
        confirmar: 'Archivar',
    },
    duplicar: {
        titulo: '¿Duplicar el producto?',
        descripcion:
            'Se crea un borrador con sus variantes (SKU nuevos, sin existencias), personalización y colecciones. La multimedia no se copia.',
        confirmar: 'Duplicar',
    },
};

const rutasAccion = {
    publicar,
    despublicar,
    archivar,
    duplicar,
} as const;

function pedirAccion(accion: AccionEstado): void {
    accionPendiente.value = accion;
    confirmacionAbierta.value = true;
}

function ejecutarAccion(): void {
    const accion = accionPendiente.value;

    if (!accion) {
        return;
    }

    router.visit(rutasAccion[accion](props.producto.id), {
        preserveScroll: true,
        onStart: () => {
            procesandoAccion.value = true;
        },
        onFinish: () => {
            procesandoAccion.value = false;
            confirmacionAbierta.value = false;
        },
    });
}

const textoAccionActual = computed(() =>
    accionPendiente.value ? textosAccion[accionPendiente.value] : null,
);
</script>

<template>
    <Head :title="producto.nombre" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="producto.nombre">
            <div
                class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
            >
                <IndicadorEstado
                    :etiqueta="producto.estado_etiqueta"
                    :tono="tonoEstadoProducto(producto.estado)"
                />
                <span class="font-mono">/{{ producto.slug }}</span>
                <span v-if="producto.publicado_en"
                    >Publicado el {{ producto.publicado_en }}</span
                >
            </div>
            <template #acciones>
                <div class="flex flex-wrap gap-2">
                    <template v-if="permisos.publicar">
                        <Button
                            v-if="producto.estado !== 'publicado'"
                            type="button"
                            size="sm"
                            @click="pedirAccion('publicar')"
                        >
                            <Eye />
                            Publicar
                        </Button>
                        <Button
                            v-else
                            type="button"
                            size="sm"
                            variant="outline"
                            @click="pedirAccion('despublicar')"
                        >
                            <EyeOff />
                            Despublicar
                        </Button>
                        <Button
                            v-if="producto.estado !== 'archivado'"
                            type="button"
                            size="sm"
                            variant="outline"
                            @click="pedirAccion('archivar')"
                        >
                            <Archive />
                            Archivar
                        </Button>
                    </template>
                    <Button
                        v-if="permisos.duplicar"
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="pedirAccion('duplicar')"
                    >
                        <Copy />
                        Duplicar
                    </Button>
                </div>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 px-4 py-4 md:px-6">
            <Aviso v-if="errorEstado" tono="peligro">{{ errorEstado }}</Aviso>
            <Aviso v-if="soloLectura" titulo="Solo lectura">
                No tienes permiso para modificar este producto.
            </Aviso>

            <Tabs default-value="general" class="gap-4">
                <TabsList class="flex-wrap">
                    <TabsTrigger value="general">Datos generales</TabsTrigger>
                    <TabsTrigger value="variantes"
                        >Precios y variantes</TabsTrigger
                    >
                    <TabsTrigger v-if="paquete" value="paquete"
                        >Componentes</TabsTrigger
                    >
                    <TabsTrigger value="multimedia">Multimedia</TabsTrigger>
                    <TabsTrigger value="personalizacion"
                        >Personalización</TabsTrigger
                    >
                    <TabsTrigger value="colecciones">Colecciones</TabsTrigger>
                    <TabsTrigger value="seo">SEO y visibilidad</TabsTrigger>
                </TabsList>

                <TabsContent value="general">
                    <form
                        class="flex max-w-4xl flex-col gap-6"
                        novalidate
                        @submit.prevent="guardar"
                    >
                        <fieldset
                            class="rounded-md border bg-surface"
                            :disabled="soloLectura"
                        >
                            <legend class="sr-only">Datos generales</legend>
                            <div class="grid gap-4 p-4 sm:grid-cols-2">
                                <CampoFormulario
                                    v-slot="{ id, invalido, describedBy }"
                                    etiqueta="Nombre"
                                    :error="formulario.errors.nombre"
                                    requerido
                                    class="sm:col-span-2"
                                >
                                    <Input
                                        :id="id"
                                        v-model="formulario.nombre"
                                        maxlength="160"
                                        :aria-invalid="invalido || undefined"
                                        :aria-describedby="describedBy"
                                        class="h-8 md:text-compacto"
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
                                        :opciones="catalogos.tipos"
                                        :invalido="invalido"
                                        :described-by="describedBy"
                                        :disabled="soloLectura"
                                    />
                                </CampoFormulario>
                                <CampoFormulario
                                    v-slot="{ id, invalido, describedBy }"
                                    etiqueta="Categoría"
                                    :error="
                                        formulario.errors.categoria_producto_id
                                    "
                                    opcional
                                >
                                    <CampoSelect
                                        :id="id"
                                        v-model="
                                            formulario.categoria_producto_id
                                        "
                                        :opciones="opcionesCategoria"
                                        texto-vacio="Sin categoría"
                                        :invalido="invalido"
                                        :described-by="describedBy"
                                        :disabled="soloLectura"
                                    />
                                </CampoFormulario>
                                <CampoFormulario
                                    v-slot="{ id, invalido, describedBy }"
                                    etiqueta="Impuesto"
                                    :error="formulario.errors.impuesto_id"
                                    :ayuda="
                                        opcionesImpuesto.length === 0
                                            ? 'No hay impuestos activos configurados.'
                                            : undefined
                                    "
                                    opcional
                                >
                                    <CampoSelect
                                        :id="id"
                                        v-model="formulario.impuesto_id"
                                        :opciones="opcionesImpuesto"
                                        texto-vacio="Sin impuesto asignado"
                                        :invalido="invalido"
                                        :described-by="describedBy"
                                        :disabled="soloLectura"
                                    />
                                </CampoFormulario>
                                <CampoFormulario
                                    v-slot="{ id, invalido, describedBy }"
                                    etiqueta="Días de fabricación"
                                    :error="formulario.errors.dias_fabricacion"
                                    opcional
                                >
                                    <Input
                                        :id="id"
                                        v-model="formulario.dias_fabricacion"
                                        type="number"
                                        min="0"
                                        max="365"
                                        :aria-invalid="invalido || undefined"
                                        :aria-describedby="describedBy"
                                        class="h-8 max-w-32 text-right tabular-nums md:text-compacto"
                                    />
                                </CampoFormulario>
                                <div class="flex flex-col gap-2 sm:col-span-2">
                                    <label
                                        class="flex items-center gap-2 text-compacto"
                                    >
                                        <Checkbox
                                            v-model="
                                                formulario.precio_incluye_impuestos
                                            "
                                            :disabled="soloLectura"
                                        />
                                        Los precios incluyen impuestos
                                    </label>
                                    <label
                                        class="flex items-center gap-2 text-compacto"
                                    >
                                        <Checkbox
                                            v-model="
                                                formulario.requiere_aprobacion_diseno
                                            "
                                            :disabled="soloLectura"
                                        />
                                        Requiere aprobación de diseño del
                                        cliente
                                    </label>
                                </div>
                            </div>
                        </fieldset>

                        <fieldset
                            class="rounded-md border bg-surface"
                            :disabled="soloLectura"
                        >
                            <legend class="sr-only">Descripciones</legend>
                            <div class="border-b px-4 py-2.5">
                                <h2 class="text-compacto font-medium">
                                    Descripciones
                                </h2>
                                <p class="text-xs text-muted-foreground">
                                    Texto plano; los saltos de línea se
                                    respetan. No se admite HTML.
                                </p>
                            </div>
                            <div class="grid gap-4 p-4">
                                <CampoFormulario
                                    v-slot="{ id, invalido, describedBy }"
                                    etiqueta="Descripción corta"
                                    :error="formulario.errors.descripcion_corta"
                                    opcional
                                >
                                    <Textarea
                                        :id="id"
                                        v-model="formulario.descripcion_corta"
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
                                >
                                    <Textarea
                                        :id="id"
                                        v-model="formulario.descripcion"
                                        rows="6"
                                        maxlength="10000"
                                        :aria-invalid="invalido || undefined"
                                        :aria-describedby="describedBy"
                                        class="md:text-compacto"
                                    />
                                </CampoFormulario>
                                <CampoFormulario
                                    v-slot="{ id, invalido, describedBy }"
                                    etiqueta="Instrucciones de cuidado"
                                    :error="
                                        formulario.errors.instrucciones_cuidado
                                    "
                                    opcional
                                >
                                    <Textarea
                                        :id="id"
                                        v-model="
                                            formulario.instrucciones_cuidado
                                        "
                                        rows="3"
                                        maxlength="5000"
                                        :aria-invalid="invalido || undefined"
                                        :aria-describedby="describedBy"
                                        class="md:text-compacto"
                                    />
                                </CampoFormulario>
                                <CampoFormulario
                                    v-slot="{ id, invalido, describedBy }"
                                    etiqueta="Condiciones de envío"
                                    :error="formulario.errors.condiciones_envio"
                                    opcional
                                >
                                    <Textarea
                                        :id="id"
                                        v-model="formulario.condiciones_envio"
                                        rows="3"
                                        maxlength="5000"
                                        :aria-invalid="invalido || undefined"
                                        :aria-describedby="describedBy"
                                        class="md:text-compacto"
                                    />
                                </CampoFormulario>
                            </div>
                        </fieldset>

                        <div
                            v-if="!soloLectura"
                            class="flex items-center gap-3"
                        >
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="formulario.processing"
                            >
                                <Spinner v-if="formulario.processing" />
                                Guardar cambios
                            </Button>
                            <span
                                v-if="formulario.isDirty"
                                class="text-xs text-muted-foreground"
                                >Cambios sin guardar</span
                            >
                        </div>
                    </form>
                </TabsContent>

                <TabsContent value="variantes">
                    <SeccionVariantes
                        :producto-id="producto.id"
                        :variantes="variantes"
                        :atributos-producto="atributosProducto"
                        :atributos-catalogo="catalogos.atributos"
                        :atributos-seleccionados="producto.atributos"
                        :historial="historialPrecios"
                        :permisos="permisos"
                    />
                </TabsContent>

                <TabsContent v-if="paquete" value="paquete">
                    <SeccionPaquete
                        :producto-id="producto.id"
                        :paquete="paquete"
                        :puede-editar="permisos.editar"
                    />
                </TabsContent>

                <TabsContent value="multimedia">
                    <SeccionMultimedia
                        :producto-id="producto.id"
                        :multimedia="multimedia"
                        :puede-editar="permisos.editar"
                    />
                </TabsContent>

                <TabsContent value="personalizacion">
                    <SeccionPersonalizacion
                        :producto-id="producto.id"
                        :opciones="opcionesPersonalizacion"
                        :tipos="catalogos.tiposPersonalizacion"
                        :puede-editar="permisos.editar"
                        :puede-editar-precios="permisos.precios"
                    />
                </TabsContent>

                <TabsContent value="colecciones">
                    <section
                        class="max-w-4xl rounded-md border bg-surface"
                        aria-labelledby="titulo-colecciones"
                    >
                        <div class="border-b px-4 py-2.5">
                            <h2
                                id="titulo-colecciones"
                                class="text-compacto font-medium"
                            >
                                Colecciones
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                El orden dentro de cada colección se ajusta
                                desde la colección.
                            </p>
                        </div>
                        <div class="flex flex-col gap-3 p-4">
                            <p
                                v-if="catalogos.colecciones.length === 0"
                                class="text-compacto text-muted-foreground"
                            >
                                No hay colecciones registradas.
                            </p>
                            <fieldset
                                v-else
                                class="flex flex-wrap gap-x-5 gap-y-2"
                                :disabled="soloLectura"
                            >
                                <legend class="sr-only">
                                    Colecciones del producto
                                </legend>
                                <label
                                    v-for="coleccion in catalogos.colecciones"
                                    :key="coleccion.id"
                                    class="flex items-center gap-2 text-compacto"
                                >
                                    <Checkbox
                                        :model-value="
                                            formularioColecciones.colecciones.includes(
                                                coleccion.id,
                                            )
                                        "
                                        :disabled="soloLectura"
                                        @update:model-value="
                                            (marcado) =>
                                                alternarColeccion(
                                                    coleccion.id,
                                                    marcado,
                                                )
                                        "
                                    />
                                    {{ coleccion.nombre }}
                                </label>
                            </fieldset>
                            <InputError
                                :message="
                                    formularioColecciones.errors.colecciones
                                "
                            />
                            <div
                                v-if="
                                    !soloLectura &&
                                    catalogos.colecciones.length > 0
                                "
                            >
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    :disabled="
                                        formularioColecciones.processing ||
                                        !formularioColecciones.isDirty
                                    "
                                    @click="guardarColecciones"
                                >
                                    <Spinner
                                        v-if="formularioColecciones.processing"
                                    />
                                    Guardar colecciones
                                </Button>
                            </div>
                        </div>
                    </section>
                </TabsContent>

                <TabsContent value="seo">
                    <form
                        class="flex max-w-4xl flex-col gap-6"
                        novalidate
                        @submit.prevent="guardar"
                    >
                        <fieldset
                            class="rounded-md border bg-surface"
                            :disabled="soloLectura"
                        >
                            <legend class="sr-only">SEO y visibilidad</legend>
                            <div class="grid gap-4 p-4 sm:grid-cols-2">
                                <CampoFormulario
                                    v-slot="{ id, invalido, describedBy }"
                                    etiqueta="Slug (URL)"
                                    :error="formulario.errors.slug"
                                    ayuda="Minúsculas, números y guiones. Cambiarlo rompe los enlaces existentes."
                                    requerido
                                    class="sm:col-span-2"
                                >
                                    <Input
                                        :id="id"
                                        v-model="formulario.slug"
                                        maxlength="180"
                                        :aria-invalid="invalido || undefined"
                                        :aria-describedby="describedBy"
                                        class="h-8 font-mono md:text-compacto"
                                    />
                                </CampoFormulario>
                                <CampoFormulario
                                    v-slot="{ id, invalido, describedBy }"
                                    etiqueta="Título SEO"
                                    :error="formulario.errors.seo_titulo"
                                    :ayuda="`${formulario.seo_titulo.length}/70`"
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
                                    :ayuda="`${formulario.seo_descripcion.length}/170`"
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
                                <CampoFormulario
                                    v-slot="{ id, invalido, describedBy }"
                                    etiqueta="Orden en listados"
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
                                <label
                                    class="flex items-center gap-2 self-end pb-1.5 text-compacto"
                                >
                                    <Checkbox
                                        v-model="formulario.destacado"
                                        :disabled="soloLectura"
                                    />
                                    Producto destacado
                                </label>
                            </div>
                        </fieldset>
                        <p class="text-xs text-muted-foreground">
                            La visibilidad en la tienda depende del estado
                            (publicar, despublicar o archivar desde el
                            encabezado).
                        </p>
                        <div
                            v-if="!soloLectura"
                            class="flex items-center gap-3"
                        >
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="formulario.processing"
                            >
                                <Spinner v-if="formulario.processing" />
                                Guardar cambios
                            </Button>
                            <span
                                v-if="formulario.isDirty"
                                class="text-xs text-muted-foreground"
                                >Cambios sin guardar</span
                            >
                        </div>
                    </form>
                </TabsContent>
            </Tabs>
        </div>

        <DialogoConfirmacion
            v-model:open="confirmacionAbierta"
            :titulo="textoAccionActual?.titulo ?? ''"
            :descripcion="textoAccionActual?.descripcion"
            :texto-confirmar="textoAccionActual?.confirmar"
            :procesando="procesandoAccion"
            @confirmar="ejecutarAccion"
        />
    </div>
</template>
