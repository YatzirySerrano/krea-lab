<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ExternalLink,
    Eye,
    EyeOff,
    LayoutList,
    Plus,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import CampoSelect from '@/components/catalogo/CampoSelect.vue';
import { ETIQUETAS_VARIANTES } from '@/components/contenido/admin/camposSeccion';
import FormularioSeccion from '@/components/contenido/admin/FormularioSeccion.vue';
import SelectorMedio from '@/components/contenido/admin/SelectorMedio.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    aprobar,
    despublicar,
    index,
    publicar,
    seo,
    update,
    vistaPrevia,
} from '@/routes/admin/contenido/paginas';
import {
    destroy as destroySeccion,
    reordenar,
    visibilidad,
} from '@/routes/admin/contenido/paginas/secciones';
import type { OpcionSelector } from '@/types';
import type {
    OpcionesEditor,
    PaginaEditable,
    PermisosEditor,
    SeccionEditable,
    TipoSeccionOpcion,
} from '@/types/contenidoAdmin';

const props = defineProps<{
    pagina: PaginaEditable;
    tiposSeccion: TipoSeccionOpcion[];
    superficies: OpcionSelector[];
    opciones?: OpcionesEditor;
    permisos: PermisosEditor;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Páginas', href: index() }],
    },
});

const page = usePage();
const errorPagina = computed(
    () => (page.props.errors as Record<string, string | undefined>).pagina,
);
const errorSecciones = computed(
    () => (page.props.errors as Record<string, string | undefined>).secciones,
);

const esInicio = computed(() => props.pagina.tipo === 'inicio');

const tiposPagina: OpcionSelector[] = [
    { valor: 'servicio', etiqueta: 'Servicio' },
    { valor: 'institucional', etiqueta: 'Institucional' },
    { valor: 'legal', etiqueta: 'Legal' },
];

/* Datos generales */
const formularioGeneral = useForm({
    titulo: props.pagina.titulo,
    slug: props.pagina.slug,
    tipo: props.pagina.tipo,
    requiere_aprobacion_legal: props.pagina.requiereAprobacionLegal,
});

function guardarGeneral(): void {
    formularioGeneral
        .transform((datos) =>
            esInicio.value ? { titulo: datos.titulo } : datos,
        )
        .put(update.url(props.pagina.id), { preserveScroll: true });
}

/* SEO */
const formularioSeo = useForm({
    seo_titulo: props.pagina.seo.seo_titulo ?? '',
    seo_descripcion: props.pagina.seo.seo_descripcion ?? '',
    seo_imagen_id:
        props.pagina.seo.seo_imagen_id === null
            ? ''
            : String(props.pagina.seo.seo_imagen_id),
    seo_canonica: props.pagina.seo.seo_canonica ?? '',
    indexable: props.pagina.seo.indexable,
});

function guardarSeo(): void {
    formularioSeo
        .transform((datos) => ({
            ...datos,
            seo_imagen_id:
                datos.seo_imagen_id === '' ? null : Number(datos.seo_imagen_id),
        }))
        .put(seo.url(props.pagina.id), { preserveScroll: true });
}

/* Publicación y aprobación */
const procesandoEstado = ref(false);
const confirmarAprobacion = ref(false);

function cambiarPublicacion(): void {
    const destino = props.pagina.publicada
        ? despublicar(props.pagina.id)
        : publicar(props.pagina.id);

    router.visit(destino, {
        preserveScroll: true,
        onStart: () => (procesandoEstado.value = true),
        onFinish: () => (procesandoEstado.value = false),
    });
}

function publicarCambios(): void {
    router.visit(publicar(props.pagina.id), {
        preserveScroll: true,
        onStart: () => (procesandoEstado.value = true),
        onFinish: () => (procesandoEstado.value = false),
    });
}

function aprobarVersion(): void {
    router.visit(aprobar(props.pagina.id), {
        preserveScroll: true,
        onStart: () => (procesandoEstado.value = true),
        onFinish: () => {
            procesandoEstado.value = false;
            confirmarAprobacion.value = false;
        },
    });
}

/* Secciones */
const tipoPorValor = computed(
    () =>
        new Map(props.tiposSeccion.map((tipo) => [tipo.valor, tipo] as const)),
);
const opcionesTipo = computed<OpcionSelector[]>(() =>
    props.tiposSeccion.map((tipo) => ({
        valor: tipo.valor,
        etiqueta: tipo.etiqueta,
    })),
);

const dialogoSeccion = ref(false);
const seccionEditada = ref<SeccionEditable | null>(null);
const tipoNuevo = ref('');
const claveFormulario = ref(0);

const tipoActivo = computed<TipoSeccionOpcion | undefined>(() =>
    tipoPorValor.value.get(seccionEditada.value?.tipo ?? tipoNuevo.value),
);

function abrirNueva(): void {
    seccionEditada.value = null;
    tipoNuevo.value = '';
    claveFormulario.value++;
    dialogoSeccion.value = true;
}

function abrirEdicion(seccion: SeccionEditable): void {
    seccionEditada.value = seccion;
    claveFormulario.value++;
    dialogoSeccion.value = true;
}

function alGuardarSeccion(): void {
    dialogoSeccion.value = false;
}

function mover(posicion: number, desplazamiento: -1 | 1): void {
    const ids = props.pagina.secciones.map((seccion) => seccion.id);
    const destino = posicion + desplazamiento;

    if (destino < 0 || destino >= ids.length) {
        return;
    }

    [ids[posicion], ids[destino]] = [ids[destino], ids[posicion]];
    router.put(
        reordenar.url(props.pagina.id),
        { secciones: ids },
        { preserveScroll: true },
    );
}

function alternarVisibilidad(seccion: SeccionEditable): void {
    router.patch(
        visibilidad.url({ pagina: props.pagina.id, seccion: seccion.id }),
        { visible: !seccion.visible },
        { preserveScroll: true },
    );
}

const porEliminar = ref<SeccionEditable | null>(null);
const confirmacionEliminar = ref(false);
const eliminando = ref(false);

function pedirEliminacion(seccion: SeccionEditable): void {
    porEliminar.value = seccion;
    confirmacionEliminar.value = true;
}

function eliminarSeccion(): void {
    if (!porEliminar.value) {
        return;
    }

    router.visit(
        destroySeccion({
            pagina: props.pagina.id,
            seccion: porEliminar.value.id,
        }),
        {
            preserveScroll: true,
            onStart: () => (eliminando.value = true),
            onFinish: () => {
                eliminando.value = false;
                confirmacionEliminar.value = false;
            },
        },
    );
}

function resumen(seccion: SeccionEditable): string {
    const candidatos = ['titular', 'titulo', 'linea_solida', 'texto'];

    for (const clave of candidatos) {
        const valor = seccion.datos[clave];

        if (typeof valor === 'string' && valor.trim() !== '') {
            return valor.length > 90 ? `${valor.slice(0, 90)}…` : valor;
        }
    }

    return '';
}
</script>

<template>
    <Head :title="pagina.titulo" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="pagina.titulo"
            :descripcion="`${pagina.tipoEtiqueta} · /${pagina.slug}`"
        >
            <template #acciones>
                <Button as-child variant="outline" size="sm">
                    <a
                        :href="vistaPrevia.url(pagina.id)"
                        target="_blank"
                        rel="noopener"
                    >
                        <Eye />
                        Vista previa
                    </a>
                </Button>
                <Button v-if="pagina.url" as-child variant="ghost" size="sm">
                    <a :href="pagina.url" target="_blank" rel="noopener">
                        <ExternalLink />
                        Ver publicada
                    </a>
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 px-4 py-4 md:px-6">
            <Aviso v-if="errorPagina" tono="peligro">{{ errorPagina }}</Aviso>
            <Aviso v-if="errorSecciones" tono="peligro">{{
                errorSecciones
            }}</Aviso>

            <section
                class="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-md border px-4 py-3"
                aria-label="Estado de publicación"
            >
                <div class="flex flex-wrap items-center gap-3 text-compacto">
                    <IndicadorEstado
                        :etiqueta="pagina.publicada ? 'Publicada' : 'Borrador'"
                        :tono="pagina.publicada ? 'exito' : 'neutro'"
                    />
                    <IndicadorEstado
                        v-if="pagina.cambiosSinPublicar"
                        etiqueta="Cambios sin publicar"
                        tono="advertencia"
                    />
                    <IndicadorEstado
                        v-if="pagina.pendienteAprobacion"
                        etiqueta="Pendiente de aprobación legal"
                        tono="advertencia"
                    />
                    <span
                        v-if="pagina.publicadaEn"
                        class="text-xs text-muted-foreground"
                        >Publicada el {{ pagina.publicadaEn }}</span
                    >
                    <span
                        v-if="
                            pagina.requiereAprobacionLegal &&
                            pagina.aprobadaEn &&
                            !pagina.pendienteAprobacion
                        "
                        class="text-xs text-muted-foreground"
                        >Aprobada el {{ pagina.aprobadaEn
                        }}{{
                            pagina.aprobadaPor
                                ? ` por ${pagina.aprobadaPor}`
                                : ''
                        }}</span
                    >
                </div>
                <div class="ml-auto flex flex-wrap gap-2">
                    <Button
                        v-if="
                            permisos.publicar &&
                            pagina.publicada &&
                            pagina.cambiosSinPublicar
                        "
                        type="button"
                        size="sm"
                        :disabled="procesandoEstado"
                        @click="publicarCambios"
                    >
                        Publicar cambios
                    </Button>
                    <Button
                        v-if="permisos.publicar"
                        type="button"
                        size="sm"
                        :variant="pagina.publicada ? 'outline' : 'default'"
                        :disabled="procesandoEstado"
                        @click="cambiarPublicacion"
                    >
                        <Spinner v-if="procesandoEstado" />
                        {{ pagina.publicada ? 'Despublicar' : 'Publicar' }}
                    </Button>
                    <Button
                        v-if="
                            permisos.aprobarLegal &&
                            pagina.requiereAprobacionLegal &&
                            pagina.publicada &&
                            pagina.pendienteAprobacion
                        "
                        type="button"
                        size="sm"
                        variant="outline"
                        :disabled="procesandoEstado"
                        @click="confirmarAprobacion = true"
                    >
                        Aprobar versión legal
                    </Button>
                </div>
            </section>

            <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <section
                    class="flex flex-col gap-3"
                    aria-labelledby="titulo-secciones"
                >
                    <div class="flex items-center justify-between gap-2">
                        <h2
                            id="titulo-secciones"
                            class="text-sm font-semibold text-foreground"
                        >
                            Secciones del borrador
                        </h2>
                        <Button
                            v-if="permisos.editar"
                            type="button"
                            size="sm"
                            @click="abrirNueva"
                        >
                            <Plus />
                            Agregar sección
                        </Button>
                    </div>

                    <ol
                        v-if="pagina.secciones.length > 0"
                        class="flex flex-col divide-y rounded-md border"
                    >
                        <li
                            v-for="(seccion, posicion) in pagina.secciones"
                            :key="seccion.id"
                            class="flex items-center gap-3 px-3 py-2"
                            :class="{ 'opacity-60': !seccion.visible }"
                        >
                            <span
                                class="w-5 text-right text-xs text-muted-foreground tabular-nums"
                                >{{ posicion + 1 }}</span
                            >
                            <div class="min-w-0 flex-1">
                                <p
                                    class="text-compacto font-medium text-foreground"
                                >
                                    {{ seccion.tipoEtiqueta }}
                                    <span
                                        class="font-normal text-muted-foreground"
                                    >
                                        ·
                                        {{
                                            ETIQUETAS_VARIANTES[
                                                seccion.variante
                                            ] ?? seccion.variante
                                        }}
                                        · {{ seccion.superficie }}
                                    </span>
                                </p>
                                <p
                                    v-if="resumen(seccion)"
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ resumen(seccion) }}
                                </p>
                            </div>
                            <div
                                v-if="permisos.editar"
                                class="flex shrink-0 items-center gap-0.5"
                            >
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    class="size-7"
                                    :disabled="posicion === 0"
                                    aria-label="Subir sección"
                                    @click="mover(posicion, -1)"
                                >
                                    <ArrowUp />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    class="size-7"
                                    :disabled="
                                        posicion === pagina.secciones.length - 1
                                    "
                                    aria-label="Bajar sección"
                                    @click="mover(posicion, 1)"
                                >
                                    <ArrowDown />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    class="size-7"
                                    :aria-label="
                                        seccion.visible
                                            ? 'Ocultar sección'
                                            : 'Mostrar sección'
                                    "
                                    @click="alternarVisibilidad(seccion)"
                                >
                                    <Eye v-if="seccion.visible" />
                                    <EyeOff v-else />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="h-7"
                                    @click="abrirEdicion(seccion)"
                                >
                                    Editar
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="h-7 text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                                    @click="pedirEliminacion(seccion)"
                                >
                                    Eliminar
                                </Button>
                            </div>
                        </li>
                    </ol>
                    <EstadoVacio
                        v-else
                        :icono="LayoutList"
                        titulo="La página aún no tiene secciones"
                        descripcion="Agrega secciones al borrador y publícalas cuando estén listas."
                    />
                    <p class="text-xs text-muted-foreground">
                        Los cambios en las secciones se guardan en el borrador y
                        no llegan al sitio hasta publicar.
                    </p>
                </section>

                <aside class="flex flex-col gap-4">
                    <form
                        class="flex flex-col gap-3 rounded-md border p-4"
                        novalidate
                        aria-labelledby="titulo-generales"
                        @submit.prevent="guardarGeneral"
                    >
                        <h2
                            id="titulo-generales"
                            class="text-sm font-semibold text-foreground"
                        >
                            Datos generales
                        </h2>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Título"
                            :error="formularioGeneral.errors.titulo"
                            requerido
                        >
                            <Input
                                :id="id"
                                v-model="formularioGeneral.titulo"
                                maxlength="160"
                                :disabled="!permisos.editar"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="h-8 md:text-compacto"
                            />
                        </CampoFormulario>
                        <template v-if="!esInicio">
                            <CampoFormulario
                                v-slot="{ id, invalido, describedBy }"
                                etiqueta="Identificador (slug)"
                                :error="formularioGeneral.errors.slug"
                                requerido
                            >
                                <Input
                                    :id="id"
                                    v-model="formularioGeneral.slug"
                                    maxlength="140"
                                    :disabled="!permisos.editar"
                                    :aria-invalid="invalido || undefined"
                                    :aria-describedby="describedBy"
                                    class="h-8 font-mono md:text-compacto"
                                />
                            </CampoFormulario>
                            <CampoFormulario
                                v-slot="{ id, invalido, describedBy }"
                                etiqueta="Tipo"
                                :error="formularioGeneral.errors.tipo"
                                requerido
                            >
                                <CampoSelect
                                    :id="id"
                                    v-model="formularioGeneral.tipo"
                                    :opciones="tiposPagina"
                                    :disabled="!permisos.editar"
                                    :invalido="invalido"
                                    :described-by="describedBy"
                                />
                            </CampoFormulario>
                            <label
                                class="flex items-center gap-2 text-compacto"
                            >
                                <Checkbox
                                    v-model="
                                        formularioGeneral.requiere_aprobacion_legal
                                    "
                                    :disabled="
                                        !permisos.editar ||
                                        formularioGeneral.tipo === 'legal'
                                    "
                                />
                                Requiere aprobación legal
                            </label>
                        </template>
                        <div v-if="permisos.editar" class="flex justify-end">
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="formularioGeneral.processing"
                            >
                                <Spinner v-if="formularioGeneral.processing" />
                                Guardar
                            </Button>
                        </div>
                    </form>

                    <form
                        v-if="permisos.seo"
                        class="flex flex-col gap-3 rounded-md border p-4"
                        novalidate
                        aria-labelledby="titulo-seo"
                        @submit.prevent="guardarSeo"
                    >
                        <h2
                            id="titulo-seo"
                            class="text-sm font-semibold text-foreground"
                        >
                            SEO
                        </h2>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Título SEO"
                            :error="formularioSeo.errors.seo_titulo"
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="formularioSeo.seo_titulo"
                                maxlength="70"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="h-8 md:text-compacto"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Descripción SEO"
                            :error="formularioSeo.errors.seo_descripcion"
                            opcional
                        >
                            <Textarea
                                :id="id"
                                v-model="formularioSeo.seo_descripcion"
                                rows="3"
                                maxlength="170"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="md:text-compacto"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Imagen para redes"
                            :error="formularioSeo.errors.seo_imagen_id"
                            opcional
                        >
                            <SelectorMedio
                                :id="id"
                                v-model="formularioSeo.seo_imagen_id"
                                :medios="opciones?.medios"
                                solo-imagenes
                                :invalido="invalido"
                                :described-by="describedBy"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="URL canónica"
                            :error="formularioSeo.errors.seo_canonica"
                            ayuda="Vacío = la dirección pública de la página."
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="formularioSeo.seo_canonica"
                                maxlength="255"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="h-8 font-mono md:text-compacto"
                            />
                        </CampoFormulario>
                        <label class="flex items-center gap-2 text-compacto">
                            <Checkbox v-model="formularioSeo.indexable" />
                            Permitir indexación en buscadores
                        </label>
                        <div class="flex justify-end">
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="formularioSeo.processing"
                            >
                                <Spinner v-if="formularioSeo.processing" />
                                Guardar SEO
                            </Button>
                        </div>
                    </form>
                </aside>
            </div>
        </div>

        <Dialog v-model:open="dialogoSeccion">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle class="text-base">
                        {{
                            seccionEditada
                                ? `Editar sección: ${seccionEditada.tipoEtiqueta}`
                                : 'Agregar sección'
                        }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        Se guarda en el borrador de la página.
                    </DialogDescription>
                </DialogHeader>

                <CampoFormulario
                    v-if="!seccionEditada"
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Tipo de sección"
                    requerido
                >
                    <CampoSelect
                        :id="id"
                        v-model="tipoNuevo"
                        :opciones="opcionesTipo"
                        texto-vacio="Elige un tipo"
                        :invalido="invalido"
                        :described-by="describedBy"
                    />
                </CampoFormulario>

                <FormularioSeccion
                    v-if="tipoActivo"
                    :key="`${claveFormulario}-${tipoActivo.valor}`"
                    form-id="formulario-seccion"
                    :pagina-id="pagina.id"
                    :tipo="tipoActivo"
                    :seccion="seccionEditada"
                    :superficies="superficies"
                    :opciones="opciones"
                    @guardada="alGuardarSeccion"
                />
            </DialogContent>
        </Dialog>

        <DialogoConfirmacion
            v-model:open="confirmacionEliminar"
            :titulo="
                porEliminar
                    ? `¿Eliminar la sección «${porEliminar.tipoEtiqueta}»?`
                    : '¿Eliminar la sección?'
            "
            descripcion="Se elimina del borrador. La versión publicada no cambia hasta volver a publicar."
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminarSeccion"
        />

        <DialogoConfirmacion
            v-model:open="confirmarAprobacion"
            titulo="¿Aprobar la versión publicada?"
            descripcion="Apruebas el texto legal tal como está publicado ahora. Si después se publica otra versión, la página volverá a quedar pendiente de aprobación."
            texto-confirmar="Aprobar"
            :procesando="procesandoEstado"
            @confirmar="aprobarVersion"
        />
    </div>
</template>
