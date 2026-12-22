<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { formatearCantidad } from '@/components/inventario/formato';
import {
    claseEncabezadoSeccion,
    claseInput,
    claseSeccion,
    claseSelect,
    formatearMinutos,
    formatearPorcentaje,
} from '@/components/maquinaria/presentacion';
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
import {
    destroy as eliminarComponente,
    store as guardarComponente,
    update as actualizarComponente,
} from '@/routes/admin/produccion/componentes';
import { show as costeoReceta } from '@/routes/admin/produccion/costeo';
import {
    destroy as eliminarOperacion,
    store as guardarOperacion,
    update as actualizarOperacion,
} from '@/routes/admin/produccion/operaciones';
import {
    index,
    show as detalleReceta,
} from '@/routes/admin/produccion/recetas';
import {
    activar,
    destroy as eliminarVersion,
    show,
    store as crearVersion,
    update,
} from '@/routes/admin/produccion/versiones';
import type { BreadcrumbItem, ColumnaTabla, TonoSemantico } from '@/types';
import type {
    ComponenteReceta,
    EstadoVersionReceta,
    OpcionesEditorReceta,
    OperacionReceta,
    VersionRecetaDatos,
} from '@/types/produccion';

const props = defineProps<{
    version: VersionRecetaDatos;
    componentes: ComponenteReceta[];
    operaciones: OperacionReceta[];
    opciones: OpcionesEditorReceta | null;
    permisos: {
        editar: boolean;
        crearVersion: boolean;
        activar: boolean;
        verCosteo: boolean;
    };
}>();

defineOptions({
    layout: (paginaProps: {
        version: {
            id: number;
            numero: number;
            receta: { id: number; nombre: string };
        };
    }) => ({
        breadcrumbs: [
            { title: 'Recetas', href: index() },
            {
                title: paginaProps.version.receta.nombre,
                href: detalleReceta(paginaProps.version.receta.id),
            },
            {
                title: `Versión ${paginaProps.version.numero}`,
                href: show(paginaProps.version.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

const tonosVersion: Record<EstadoVersionReceta, TonoSemantico> = {
    borrador: 'info',
    activa: 'exito',
    retirada: 'neutro',
};

const puedeEditar = computed(
    () =>
        props.permisos.editar &&
        props.version.editable &&
        props.opciones !== null,
);

const page = usePage();
const errorVersion = computed(() => {
    const errores = page.props.errors as Record<string, string | undefined>;

    return errores.version ?? errores.estado ?? errores.base;
});

const procesando = ref(false);

const opcionesVisita = {
    preserveScroll: true,
    onStart: () => (procesando.value = true),
    onFinish: () => (procesando.value = false),
};

/* Notas */

const formularioNotas = useForm({ notas: props.version.notas ?? '' });

function guardarNotas(): void {
    formularioNotas.submit(update(props.version.id), {
        preserveScroll: true,
        onSuccess: () => formularioNotas.defaults(),
    });
}

/* Componentes */

const columnasComponentes = computed<ColumnaTabla[]>(() => [
    { clave: 'articulo', titulo: 'Artículo' },
    { clave: 'tipo', titulo: 'Tipo', ocultarEnMovil: true },
    { clave: 'cantidad', titulo: 'Cantidad por unidad', alineacion: 'derecha' },
    {
        clave: 'merma_porcentaje',
        titulo: 'Merma',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    ...(puedeEditar.value
        ? [
              {
                  clave: 'acciones',
                  titulo: 'Acciones',
                  alineacion: 'derecha' as const,
              },
          ]
        : []),
]);

const dialogoComponente = ref(false);
const componenteEditado = ref<ComponenteReceta | null>(null);

const formularioComponente = useForm({
    tipo: 'material',
    articulo_inventario_id: '',
    cantidad: '',
    unidad_medida_id: '',
    merma_porcentaje: '',
    notas: '',
});

const articuloSeleccionado = computed(
    () =>
        props.opciones?.articulos.find(
            (articulo) =>
                String(articulo.id) ===
                formularioComponente.articulo_inventario_id,
        ) ?? null,
);

const unidadesCompatibles = computed(() => {
    const unidades = props.opciones?.unidades ?? [];
    const articulo = articuloSeleccionado.value;

    return articulo
        ? unidades.filter((unidad) => unidad.magnitud === articulo.magnitud)
        : unidades;
});

function alCambiarArticulo(): void {
    const articulo = articuloSeleccionado.value;

    if (articulo) {
        formularioComponente.unidad_medida_id = String(
            articulo.unidad_medida_id,
        );
    }
}

function abrirComponente(componente: ComponenteReceta | null): void {
    componenteEditado.value = componente;
    formularioComponente.clearErrors();
    formularioComponente.tipo = componente?.tipo ?? 'material';
    formularioComponente.articulo_inventario_id = componente
        ? String(componente.articulo_inventario_id)
        : '';
    formularioComponente.cantidad = componente?.cantidad ?? '';
    formularioComponente.unidad_medida_id = componente
        ? String(componente.unidad_medida_id)
        : '';
    formularioComponente.merma_porcentaje = componente?.merma_porcentaje ?? '';
    formularioComponente.notas = componente?.notas ?? '';
    dialogoComponente.value = true;
}

function enviarComponente(): void {
    const ruta = componenteEditado.value
        ? actualizarComponente({
              version: props.version.id,
              componente: componenteEditado.value.id,
          })
        : guardarComponente(props.version.id);

    formularioComponente.submit(ruta, {
        preserveScroll: true,
        onSuccess: () => {
            dialogoComponente.value = false;
        },
    });
}

/* Operaciones */

const columnasOperaciones = computed<ColumnaTabla[]>(() => [
    { clave: 'secuencia', titulo: 'Sec.', alineacion: 'derecha' },
    { clave: 'nombre', titulo: 'Operación' },
    { clave: 'maquina', titulo: 'Máquina', ocultarEnMovil: true },
    {
        clave: 'minutos_maquina',
        titulo: 'Máquina por lote',
        alineacion: 'derecha',
    },
    {
        clave: 'unidades_por_lote',
        titulo: 'Unidades por lote',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'minutos_preparacion',
        titulo: 'Preparación',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'minutos_mano_obra',
        titulo: 'Mano de obra por lote',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    ...(puedeEditar.value
        ? [
              {
                  clave: 'acciones',
                  titulo: 'Acciones',
                  alineacion: 'derecha' as const,
              },
          ]
        : []),
]);

const dialogoOperacion = ref(false);
const operacionEditada = ref<OperacionReceta | null>(null);

const formularioOperacion = useForm({
    secuencia: '',
    nombre: '',
    tipo_maquina_id: '',
    maquina_id: '',
    minutos_maquina: '0',
    unidades_por_lote: '1',
    minutos_preparacion: '0',
    minutos_mano_obra: '0',
    notas: '',
});

const maquinasDelTipo = computed(() =>
    (props.opciones?.maquinas ?? []).filter(
        (maquina) =>
            String(maquina.tipo_maquina_id) ===
            formularioOperacion.tipo_maquina_id,
    ),
);

function alCambiarTipoMaquina(): void {
    formularioOperacion.maquina_id = '';

    if (formularioOperacion.tipo_maquina_id === '') {
        formularioOperacion.minutos_maquina = '0';
    }
}

function siguienteSecuencia(): string {
    const maxima = props.operaciones.reduce(
        (mayor, operacion) => Math.max(mayor, operacion.secuencia),
        0,
    );

    return String(Math.min(999, maxima + 10));
}

function abrirOperacion(operacion: OperacionReceta | null): void {
    operacionEditada.value = operacion;
    formularioOperacion.clearErrors();
    formularioOperacion.secuencia = operacion
        ? String(operacion.secuencia)
        : siguienteSecuencia();
    formularioOperacion.nombre = operacion?.nombre ?? '';
    formularioOperacion.tipo_maquina_id =
        operacion?.tipo_maquina_id !== null &&
        operacion?.tipo_maquina_id !== undefined
            ? String(operacion.tipo_maquina_id)
            : '';
    formularioOperacion.maquina_id =
        operacion?.maquina_id !== null && operacion?.maquina_id !== undefined
            ? String(operacion.maquina_id)
            : '';
    formularioOperacion.minutos_maquina = operacion?.minutos_maquina ?? '0';
    formularioOperacion.unidades_por_lote = operacion?.unidades_por_lote ?? '1';
    formularioOperacion.minutos_preparacion =
        operacion?.minutos_preparacion ?? '0';
    formularioOperacion.minutos_mano_obra = operacion?.minutos_mano_obra ?? '0';
    formularioOperacion.notas = operacion?.notas ?? '';
    dialogoOperacion.value = true;
}

function enviarOperacion(): void {
    const ruta = operacionEditada.value
        ? actualizarOperacion({
              version: props.version.id,
              operacion: operacionEditada.value.id,
          })
        : guardarOperacion(props.version.id);

    formularioOperacion.submit(ruta, {
        preserveScroll: true,
        onSuccess: () => {
            dialogoOperacion.value = false;
        },
    });
}

/* Confirmaciones */

type Confirmacion =
    | { tipo: 'componente'; componente: ComponenteReceta }
    | { tipo: 'operacion'; operacion: OperacionReceta }
    | { tipo: 'activar' }
    | { tipo: 'eliminar' };

const confirmacion = ref<Confirmacion | null>(null);
const dialogoConfirmacion = computed({
    get: () => confirmacion.value !== null,
    set: (abierto: boolean) => {
        if (!abierto) {
            confirmacion.value = null;
        }
    },
});

const textoConfirmacion = computed(() => {
    const actual = confirmacion.value;

    switch (actual?.tipo) {
        case 'componente':
            return {
                titulo: 'Quitar componente',
                descripcion: `Se quitará «${actual.componente.articulo}» del borrador.`,
                confirmar: 'Quitar',
                tono: 'peligro' as const,
            };
        case 'operacion':
            return {
                titulo: 'Quitar operación',
                descripcion: `Se quitará «${actual.operacion.nombre}» del borrador.`,
                confirmar: 'Quitar',
                tono: 'peligro' as const,
            };
        case 'activar':
            return {
                titulo: `Activar la versión ${props.version.numero}`,
                descripcion:
                    'La versión activa actual, si existe, quedará retirada. Esta versión ya no podrá editarse.',
                confirmar: 'Activar versión',
                tono: 'neutro' as const,
            };
        case 'eliminar':
            return {
                titulo: `Eliminar el borrador ${props.version.numero}`,
                descripcion:
                    'Se eliminarán el borrador, sus componentes y sus operaciones.',
                confirmar: 'Eliminar borrador',
                tono: 'peligro' as const,
            };
        default:
            return {
                titulo: '',
                descripcion: '',
                confirmar: '',
                tono: 'neutro' as const,
            };
    }
});

function confirmar(): void {
    const actual = confirmacion.value;

    if (!actual) {
        return;
    }

    const ruta =
        actual.tipo === 'componente'
            ? eliminarComponente({
                  version: props.version.id,
                  componente: actual.componente.id,
              })
            : actual.tipo === 'operacion'
              ? eliminarOperacion({
                    version: props.version.id,
                    operacion: actual.operacion.id,
                })
              : actual.tipo === 'activar'
                ? activar(props.version.id)
                : eliminarVersion(props.version.id);

    router.visit(ruta, {
        ...opcionesVisita,
        onFinish: () => {
            procesando.value = false;
            confirmacion.value = null;
        },
    });
}

function nuevaVersionDesdeEsta(): void {
    router.visit(crearVersion(props.version.receta.id), {
        ...opcionesVisita,
        data: { base_version_id: props.version.id },
    });
}

const vacia = computed(
    () => props.componentes.length === 0 && props.operaciones.length === 0,
);
</script>

<template>
    <Head :title="`${version.receta.nombre} · versión ${version.numero}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="`${version.receta.nombre} · versión ${version.numero}`"
            :descripcion="`${version.receta.producto} · ${version.receta.variante ?? 'Todas las variantes'}`"
        >
            <template #acciones>
                <IndicadorEstado
                    :etiqueta="version.estado_etiqueta"
                    :tono="tonosVersion[version.estado]"
                />
                <Button
                    v-if="permisos.verCosteo"
                    as-child
                    size="sm"
                    variant="outline"
                >
                    <Link
                        :href="
                            costeoReceta(version.receta.id, {
                                query: { version: version.id },
                            })
                        "
                        >Ver costo</Link
                    >
                </Button>
                <Button
                    v-if="puedeEditar"
                    size="sm"
                    variant="outline"
                    :disabled="procesando"
                    @click="confirmacion = { tipo: 'eliminar' }"
                >
                    <Trash2 />
                    Eliminar borrador
                </Button>
                <Button
                    v-if="
                        permisos.activar &&
                        version.estado === 'borrador' &&
                        !vacia
                    "
                    size="sm"
                    :disabled="procesando"
                    data-test="activar-version"
                    @click="confirmacion = { tipo: 'activar' }"
                >
                    Activar versión
                </Button>
                <Button
                    v-if="!version.editable && permisos.crearVersion"
                    size="sm"
                    :disabled="procesando"
                    @click="nuevaVersionDesdeEsta"
                >
                    <Plus />
                    Nueva versión a partir de esta
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso v-if="errorVersion" tono="peligro">
                {{ errorVersion }}
            </Aviso>

            <Aviso
                v-if="!version.editable"
                tono="info"
                titulo="Versión de solo lectura"
            >
                {{
                    version.usada
                        ? 'Esta versión ya se usó en producción o costeo y no se modifica.'
                        : 'Solo los borradores se editan.'
                }}
                Para cambiar componentes u operaciones crea una versión nueva a
                partir de esta.
            </Aviso>

            <dl
                v-if="version.vigente_desde || version.retirada_en"
                class="flex flex-wrap gap-x-8 gap-y-1 text-compacto"
            >
                <div v-if="version.vigente_desde" class="flex gap-2">
                    <dt class="text-muted-foreground">Vigente desde</dt>
                    <dd>{{ version.vigente_desde }}</dd>
                </div>
                <div v-if="version.retirada_en" class="flex gap-2">
                    <dt class="text-muted-foreground">Retirada</dt>
                    <dd>{{ version.retirada_en }}</dd>
                </div>
            </dl>

            <section
                :class="claseSeccion"
                aria-labelledby="seccion-componentes"
            >
                <div :class="claseEncabezadoSeccion">
                    <h2
                        id="seccion-componentes"
                        class="text-compacto font-medium"
                    >
                        Componentes
                    </h2>
                    <Button
                        v-if="puedeEditar"
                        size="sm"
                        variant="outline"
                        data-test="agregar-componente"
                        @click="abrirComponente(null)"
                    >
                        <Plus />
                        Agregar componente
                    </Button>
                </div>
                <DataTable
                    :columnas="columnasComponentes"
                    :filas="componentes"
                    etiqueta="Componentes de la versión"
                    titulo-vacio="Sin componentes"
                    descripcion-vacia="Agrega los materiales, insumos y empaque que consume una unidad."
                >
                    <template #celda-articulo="{ fila }">
                        <div class="min-w-0">
                            <span class="block font-medium">{{
                                fila.articulo
                            }}</span>
                            <span
                                v-if="fila.sku || fila.notas"
                                class="block text-xs text-muted-foreground"
                                >{{
                                    [fila.sku, fila.notas]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}</span
                            >
                        </div>
                    </template>
                    <template #celda-tipo="{ fila }">
                        {{ fila.tipo_etiqueta }}
                    </template>
                    <template #celda-cantidad="{ fila }">
                        <span class="tabular-nums"
                            >{{ formatearCantidad(fila.cantidad) }}
                            {{ fila.unidad }}</span
                        >
                    </template>
                    <template #celda-merma_porcentaje="{ fila }">
                        <span class="tabular-nums">{{
                            fila.merma_porcentaje === null
                                ? 'Tarifa general'
                                : formatearPorcentaje(fila.merma_porcentaje)
                        }}</span>
                    </template>
                    <template #celda-acciones="{ fila }">
                        <div class="flex justify-end gap-1">
                            <Button
                                size="icon-sm"
                                variant="ghost"
                                :aria-label="`Editar ${fila.articulo}`"
                                @click="abrirComponente(fila)"
                            >
                                <Pencil />
                            </Button>
                            <Button
                                size="icon-sm"
                                variant="ghost"
                                :aria-label="`Quitar ${fila.articulo}`"
                                @click="
                                    confirmacion = {
                                        tipo: 'componente',
                                        componente: fila,
                                    }
                                "
                            >
                                <Trash2 />
                            </Button>
                        </div>
                    </template>
                </DataTable>
            </section>

            <section
                :class="claseSeccion"
                aria-labelledby="seccion-operaciones"
            >
                <div :class="claseEncabezadoSeccion">
                    <h2
                        id="seccion-operaciones"
                        class="text-compacto font-medium"
                    >
                        Operaciones
                    </h2>
                    <Button
                        v-if="puedeEditar"
                        size="sm"
                        variant="outline"
                        data-test="agregar-operacion"
                        @click="abrirOperacion(null)"
                    >
                        <Plus />
                        Agregar operación
                    </Button>
                </div>
                <DataTable
                    :columnas="columnasOperaciones"
                    :filas="operaciones"
                    etiqueta="Operaciones de la versión"
                    titulo-vacio="Sin operaciones"
                    descripcion-vacia="Registra los pasos de máquina y mano de obra por lote."
                >
                    <template #celda-secuencia="{ fila }">
                        <span class="tabular-nums">{{ fila.secuencia }}</span>
                    </template>
                    <template #celda-nombre="{ fila }">
                        <div class="min-w-0">
                            <span class="block font-medium">{{
                                fila.nombre
                            }}</span>
                            <span
                                v-if="fila.notas"
                                class="block text-xs text-muted-foreground"
                                >{{ fila.notas }}</span
                            >
                        </div>
                    </template>
                    <template #celda-maquina="{ fila }">
                        <div class="min-w-0">
                            <span class="block">{{
                                fila.tipo_maquina ?? 'Manual'
                            }}</span>
                            <span
                                v-if="fila.maquina"
                                class="block text-xs text-muted-foreground"
                                >{{ fila.maquina }}</span
                            >
                        </div>
                    </template>
                    <template #celda-minutos_maquina="{ fila }">
                        <span class="tabular-nums">{{
                            formatearMinutos(fila.minutos_maquina)
                        }}</span>
                    </template>
                    <template #celda-unidades_por_lote="{ fila }">
                        <span class="tabular-nums">{{
                            formatearCantidad(fila.unidades_por_lote)
                        }}</span>
                    </template>
                    <template #celda-minutos_preparacion="{ fila }">
                        <span class="tabular-nums">{{
                            formatearMinutos(fila.minutos_preparacion)
                        }}</span>
                    </template>
                    <template #celda-minutos_mano_obra="{ fila }">
                        <span class="tabular-nums">{{
                            formatearMinutos(fila.minutos_mano_obra)
                        }}</span>
                    </template>
                    <template #celda-acciones="{ fila }">
                        <div class="flex justify-end gap-1">
                            <Button
                                size="icon-sm"
                                variant="ghost"
                                :aria-label="`Editar ${fila.nombre}`"
                                @click="abrirOperacion(fila)"
                            >
                                <Pencil />
                            </Button>
                            <Button
                                size="icon-sm"
                                variant="ghost"
                                :aria-label="`Quitar ${fila.nombre}`"
                                @click="
                                    confirmacion = {
                                        tipo: 'operacion',
                                        operacion: fila,
                                    }
                                "
                            >
                                <Trash2 />
                            </Button>
                        </div>
                    </template>
                </DataTable>
            </section>

            <form
                v-if="permisos.editar"
                :class="[claseSeccion, 'max-w-3xl']"
                aria-labelledby="seccion-notas"
                novalidate
                @submit.prevent="guardarNotas"
            >
                <h2
                    id="seccion-notas"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Notas de la versión
                </h2>
                <div class="flex flex-col gap-3 p-4">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Notas"
                        opcional
                        :error="formularioNotas.errors.notas"
                    >
                        <Textarea
                            :id="id"
                            v-model="formularioNotas.notas"
                            class="md:text-compacto"
                            rows="3"
                            maxlength="2000"
                            :aria-invalid="invalido"
                            :aria-describedby="describedBy"
                        />
                    </CampoFormulario>
                    <div class="flex justify-end">
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="
                                formularioNotas.processing ||
                                !formularioNotas.isDirty
                            "
                        >
                            <Spinner v-if="formularioNotas.processing" />
                            Guardar notas
                        </Button>
                    </div>
                </div>
            </form>
            <div
                v-else-if="version.notas"
                :class="[claseSeccion, 'max-w-3xl p-4 text-compacto']"
            >
                {{ version.notas }}
            </div>
        </div>

        <Dialog v-if="opciones" v-model:open="dialogoComponente">
            <DialogContent class="sm:max-w-lg">
                <form
                    class="flex flex-col gap-5"
                    novalidate
                    @submit.prevent="enviarComponente"
                >
                    <DialogHeader>
                        <DialogTitle class="text-base">{{
                            componenteEditado
                                ? 'Editar componente'
                                : 'Agregar componente'
                        }}</DialogTitle>
                        <DialogDescription class="text-compacto">
                            Cantidad consumida por una unidad terminada. La
                            unidad debe convertirse a la del artículo.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Tipo"
                            requerido
                            :error="formularioComponente.errors.tipo"
                        >
                            <select
                                :id="id"
                                v-model="formularioComponente.tipo"
                                :class="claseSelect"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            >
                                <option
                                    v-for="tipo in opciones.tiposComponente"
                                    :key="tipo.valor"
                                    :value="tipo.valor"
                                >
                                    {{ tipo.etiqueta }}
                                </option>
                            </select>
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Artículo de inventario"
                            requerido
                            :error="
                                formularioComponente.errors
                                    .articulo_inventario_id
                            "
                        >
                            <select
                                :id="id"
                                v-model="
                                    formularioComponente.articulo_inventario_id
                                "
                                :class="claseSelect"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                                @change="alCambiarArticulo"
                            >
                                <option value="" disabled>Selecciona…</option>
                                <option
                                    v-for="articulo in opciones.articulos"
                                    :key="articulo.id"
                                    :value="String(articulo.id)"
                                >
                                    {{ articulo.nombre
                                    }}{{
                                        articulo.sku ? ` · ${articulo.sku}` : ''
                                    }}
                                </option>
                            </select>
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Cantidad por unidad"
                            requerido
                            :error="formularioComponente.errors.cantidad"
                        >
                            <Input
                                :id="id"
                                v-model="formularioComponente.cantidad"
                                :class="claseInput"
                                inputmode="decimal"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Unidad"
                            requerido
                            :ayuda="
                                articuloSeleccionado
                                    ? `El artículo se controla en ${articuloSeleccionado.unidad}.`
                                    : undefined
                            "
                            :error="
                                formularioComponente.errors.unidad_medida_id
                            "
                        >
                            <select
                                :id="id"
                                v-model="formularioComponente.unidad_medida_id"
                                :class="claseSelect"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            >
                                <option value="" disabled>Selecciona…</option>
                                <option
                                    v-for="unidad in unidadesCompatibles"
                                    :key="unidad.id"
                                    :value="String(unidad.id)"
                                >
                                    {{ unidad.nombre }} ({{ unidad.clave }})
                                </option>
                            </select>
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Merma (%)"
                            opcional
                            ayuda="Vacío: se usa la merma general de las tarifas."
                            :error="
                                formularioComponente.errors.merma_porcentaje
                            "
                        >
                            <Input
                                :id="id"
                                v-model="formularioComponente.merma_porcentaje"
                                :class="claseInput"
                                inputmode="decimal"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Notas"
                            opcional
                            :error="formularioComponente.errors.notas"
                        >
                            <Input
                                :id="id"
                                v-model="formularioComponente.notas"
                                :class="claseInput"
                                maxlength="255"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>
                    </div>

                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="formularioComponente.processing"
                            @click="dialogoComponente = false"
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="formularioComponente.processing"
                        >
                            <Spinner v-if="formularioComponente.processing" />
                            Guardar componente
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-if="opciones" v-model:open="dialogoOperacion">
            <DialogContent class="sm:max-w-lg">
                <form
                    class="flex flex-col gap-5"
                    novalidate
                    @submit.prevent="enviarOperacion"
                >
                    <DialogHeader>
                        <DialogTitle class="text-base">{{
                            operacionEditada
                                ? 'Editar operación'
                                : 'Agregar operación'
                        }}</DialogTitle>
                        <DialogDescription class="text-compacto">
                            Los minutos de máquina y de mano de obra son por
                            lote; la preparación se carga una vez por corrida.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Secuencia"
                            requerido
                            :error="formularioOperacion.errors.secuencia"
                        >
                            <Input
                                :id="id"
                                v-model="formularioOperacion.secuencia"
                                :class="claseInput"
                                inputmode="numeric"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Nombre"
                            requerido
                            :error="formularioOperacion.errors.nombre"
                        >
                            <Input
                                :id="id"
                                v-model="formularioOperacion.nombre"
                                :class="claseInput"
                                maxlength="160"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Tipo de máquina"
                            opcional
                            :error="formularioOperacion.errors.tipo_maquina_id"
                        >
                            <select
                                :id="id"
                                v-model="formularioOperacion.tipo_maquina_id"
                                :class="claseSelect"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                                @change="alCambiarTipoMaquina"
                            >
                                <option value="">Manual (sin máquina)</option>
                                <option
                                    v-for="tipo in opciones.tiposMaquina"
                                    :key="tipo.valor"
                                    :value="tipo.valor"
                                >
                                    {{ tipo.etiqueta }}
                                </option>
                            </select>
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Máquina específica"
                            opcional
                            ayuda="Necesaria para costear los minutos de máquina."
                            :error="formularioOperacion.errors.maquina_id"
                        >
                            <select
                                :id="id"
                                v-model="formularioOperacion.maquina_id"
                                :class="claseSelect"
                                :disabled="
                                    formularioOperacion.tipo_maquina_id === ''
                                "
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            >
                                <option value="">Sin asignar</option>
                                <option
                                    v-for="maquina in maquinasDelTipo"
                                    :key="maquina.id"
                                    :value="String(maquina.id)"
                                >
                                    {{ maquina.etiqueta }}
                                </option>
                            </select>
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Minutos de máquina por lote"
                            requerido
                            :error="formularioOperacion.errors.minutos_maquina"
                        >
                            <Input
                                :id="id"
                                v-model="formularioOperacion.minutos_maquina"
                                :class="claseInput"
                                inputmode="decimal"
                                :disabled="
                                    formularioOperacion.tipo_maquina_id === ''
                                "
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Unidades por lote"
                            requerido
                            :error="
                                formularioOperacion.errors.unidades_por_lote
                            "
                        >
                            <Input
                                :id="id"
                                v-model="formularioOperacion.unidades_por_lote"
                                :class="claseInput"
                                inputmode="decimal"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Minutos de preparación"
                            requerido
                            :error="
                                formularioOperacion.errors.minutos_preparacion
                            "
                        >
                            <Input
                                :id="id"
                                v-model="
                                    formularioOperacion.minutos_preparacion
                                "
                                :class="claseInput"
                                inputmode="decimal"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Minutos de mano de obra por lote"
                            requerido
                            :error="
                                formularioOperacion.errors.minutos_mano_obra
                            "
                        >
                            <Input
                                :id="id"
                                v-model="formularioOperacion.minutos_mano_obra"
                                :class="claseInput"
                                inputmode="decimal"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            class="sm:col-span-2"
                            etiqueta="Notas"
                            opcional
                            :error="formularioOperacion.errors.notas"
                        >
                            <Input
                                :id="id"
                                v-model="formularioOperacion.notas"
                                :class="claseInput"
                                maxlength="255"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>
                    </div>

                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="formularioOperacion.processing"
                            @click="dialogoOperacion = false"
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="formularioOperacion.processing"
                        >
                            <Spinner v-if="formularioOperacion.processing" />
                            Guardar operación
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <DialogoConfirmacion
            v-model:open="dialogoConfirmacion"
            :titulo="textoConfirmacion.titulo"
            :descripcion="textoConfirmacion.descripcion"
            :texto-confirmar="textoConfirmacion.confirmar"
            :tono="textoConfirmacion.tono"
            :procesando="procesando"
            @confirmar="confirmar"
        />
    </div>
</template>
