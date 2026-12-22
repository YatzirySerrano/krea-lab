<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { FilePlus2, Pencil, Plus, Receipt } from '@lucide/vue';
import { computed, ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { tonoEstadoOrden } from '@/components/compras/estadoOrden';
import {
    centavosAPesos,
    formatearCantidad,
    formatearCentavos,
    formatearCostoUnitario,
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
import { Switch } from '@/components/ui/switch';
import {
    create as ordenCreate,
    show as ordenShow,
} from '@/routes/admin/compras/ordenes';
import { destroy, edit, index, show } from '@/routes/admin/compras/proveedores';
import {
    destroy as articuloDestroy,
    store as articuloStore,
} from '@/routes/admin/compras/proveedores/articulos';
import {
    destroy as contactoDestroy,
    store as contactoStore,
    update as contactoUpdate,
} from '@/routes/admin/compras/proveedores/contactos';
import { show as recepcionShow } from '@/routes/admin/compras/recepciones';
import { show as materialShow } from '@/routes/admin/inventario/materiales';
import type {
    BreadcrumbItem,
    ColumnaTabla,
    OpcionSelector,
    Paginador,
} from '@/types';
import type {
    ArticuloDeProveedor,
    ContactoProveedor,
    EstadoOrdenCompra,
    HistorialCostoProveedor,
    ProveedorDatos,
} from '@/types/compras';
import type { ArticuloResumen } from '@/types/inventario';

type OrdenReciente = {
    id: number;
    folio: string;
    estado: EstadoOrdenCompra;
    estado_etiqueta: string;
    fecha_emision: string;
    total_centavos: number;
};

const props = defineProps<{
    proveedor: ProveedorDatos;
    contactos: ContactoProveedor[];
    articulos: ArticuloDeProveedor[];
    /** null sin permiso de precios de compra ni de costos de inventario. */
    historial: Paginador<HistorialCostoProveedor> | null;
    filtroArticulo: string;
    ordenes: OrdenReciente[] | null;
    permisos: { gestionar: boolean; crearOrden: boolean };
}>();

defineOptions({
    layout: (paginaProps: {
        proveedor: { id: number; nombre_comercial: string };
    }) => ({
        breadcrumbs: [
            { title: 'Proveedores', href: index() },
            {
                title: paginaProps.proveedor.nombre_comercial,
                href: show(paginaProps.proveedor.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

/* Contactos */
const columnasContactos = computed<ColumnaTabla[]>(() => [
    { clave: 'nombre', titulo: 'Nombre' },
    { clave: 'correo', titulo: 'Correo', ocultarEnMovil: true },
    { clave: 'telefono', titulo: 'Teléfono' },
    ...(props.permisos.gestionar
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

const formularioContacto = useForm({
    nombre: '',
    puesto: '',
    correo: '',
    telefono: '',
    es_principal: false,
});
const contactoEditando = ref<ContactoProveedor | null>(null);
const dialogoContacto = ref(false);

function abrirContacto(contacto: ContactoProveedor | null): void {
    contactoEditando.value = contacto;
    formularioContacto.defaults({
        nombre: contacto?.nombre ?? '',
        puesto: contacto?.puesto ?? '',
        correo: contacto?.correo ?? '',
        telefono: contacto?.telefono ?? '',
        es_principal: contacto?.es_principal ?? props.contactos.length === 0,
    });
    formularioContacto.reset();
    formularioContacto.clearErrors();
    dialogoContacto.value = true;
}

function guardarContacto(): void {
    const destino = contactoEditando.value
        ? contactoUpdate({
              proveedor: props.proveedor.id,
              contacto: contactoEditando.value.id,
          })
        : contactoStore(props.proveedor.id);

    formularioContacto.submit(destino, {
        preserveScroll: true,
        onSuccess: () => {
            dialogoContacto.value = false;
        },
    });
}

/* Artículos que surte */
const columnasArticulos = computed<ColumnaTabla[]>(() => [
    { clave: 'nombre', titulo: 'Artículo' },
    { clave: 'sku_proveedor', titulo: 'SKU proveedor', ocultarEnMovil: true },
    {
        clave: 'costo_referencia',
        titulo: 'Costo de referencia',
        alineacion: 'derecha',
    },
    {
        clave: 'dias_entrega',
        titulo: 'Entrega (días)',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    ...(props.permisos.gestionar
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

const formularioArticulo = useForm({
    articulo_inventario_id: null as number | null,
    sku_proveedor: '',
    costo_referencia: '',
    dias_entrega: '',
    es_preferido: false,
});
const articuloSeleccionado = ref<ArticuloResumen | null>(null);
const editandoArticulo = ref(false);
const dialogoArticulo = ref(false);

function abrirArticulo(articulo: ArticuloDeProveedor | null): void {
    editandoArticulo.value = articulo !== null;
    articuloSeleccionado.value = articulo
        ? {
              id: articulo.id,
              nombre: articulo.nombre,
              sku: articulo.sku,
              tipo: '',
              unidad: articulo.unidad,
              existencia: '0',
              costo_promedio: null,
              costo_referencia: null,
              controla_lotes: false,
          }
        : null;
    formularioArticulo.defaults({
        articulo_inventario_id: articulo?.id ?? null,
        sku_proveedor: articulo?.sku_proveedor ?? '',
        costo_referencia: articulo?.costo_referencia
            ? centavosAPesos(articulo.costo_referencia)
            : '',
        dias_entrega:
            articulo?.dias_entrega === null || articulo === null
                ? ''
                : String(articulo.dias_entrega),
        es_preferido: articulo?.es_preferido ?? false,
    });
    formularioArticulo.reset();
    formularioArticulo.clearErrors();
    dialogoArticulo.value = true;
}

function alElegirArticulo(seleccionado: ArticuloResumen | null): void {
    articuloSeleccionado.value = seleccionado;
    formularioArticulo.articulo_inventario_id = seleccionado?.id ?? null;
}

function guardarArticulo(): void {
    formularioArticulo.submit(articuloStore(props.proveedor.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoArticulo.value = false;
        },
    });
}

/* Eliminaciones */
type Eliminacion =
    | { tipo: 'contacto'; id: number; nombre: string }
    | { tipo: 'articulo'; id: number; nombre: string }
    | { tipo: 'proveedor' };

const porEliminar = ref<Eliminacion | null>(null);
const dialogoEliminar = ref(false);
const eliminando = ref(false);

const textoEliminacion = computed(() => {
    const objetivo = porEliminar.value;

    if (objetivo === null) {
        return { titulo: '', descripcion: '' };
    }

    if (objetivo.tipo === 'contacto') {
        return {
            titulo: '¿Eliminar contacto?',
            descripcion: `Se eliminará a ${objetivo.nombre} de los contactos.`,
        };
    }

    if (objetivo.tipo === 'articulo') {
        return {
            titulo: '¿Quitar artículo?',
            descripcion: `«${objetivo.nombre}» dejará de figurar entre los artículos que surte este proveedor. El historial de compras se conserva.`,
        };
    }

    return {
        titulo: '¿Eliminar proveedor?',
        descripcion:
            'Si el proveedor tiene órdenes de compra, se desactivará en lugar de eliminarse.',
    };
});

function pedirEliminacion(objetivo: Eliminacion): void {
    porEliminar.value = objetivo;
    dialogoEliminar.value = true;
}

function eliminar(): void {
    const objetivo = porEliminar.value;

    if (objetivo === null) {
        return;
    }

    const destino =
        objetivo.tipo === 'contacto'
            ? contactoDestroy({
                  proveedor: props.proveedor.id,
                  contacto: objetivo.id,
              })
            : objetivo.tipo === 'articulo'
              ? articuloDestroy({
                    proveedor: props.proveedor.id,
                    articulo: objetivo.id,
                })
              : destroy(props.proveedor.id);

    router.visit(destino, {
        preserveScroll: true,
        onStart: () => {
            eliminando.value = true;
        },
        onFinish: () => {
            eliminando.value = false;
            dialogoEliminar.value = false;
        },
    });
}

/* Historial de costos */
const opcionesArticuloHistorial = computed<OpcionSelector[]>(() =>
    props.articulos.map((articulo) => ({
        valor: String(articulo.id),
        etiqueta: articulo.nombre,
    })),
);

function filtrarHistorial(articulo: string): void {
    router.get(
        show.url(props.proveedor.id),
        articulo === '' ? {} : { articulo },
        {
            preserveScroll: true,
            preserveState: true,
            replace: true,
            only: ['historial', 'filtroArticulo'],
        },
    );
}

const columnasHistorial: ColumnaTabla[] = [
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'descripcion', titulo: 'Artículo' },
    { clave: 'orden_folio', titulo: 'Orden / recepción', ocultarEnMovil: true },
    { clave: 'cantidad', titulo: 'Cantidad', alineacion: 'derecha' },
    {
        clave: 'costo_unitario',
        titulo: 'Costo unitario',
        alineacion: 'derecha',
    },
];

const columnasOrdenes: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'fecha_emision', titulo: 'Emisión' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'total_centavos', titulo: 'Total', alineacion: 'derecha' },
];

const claseSeccion = 'rounded-md border bg-surface';
const claseEncabezado =
    'flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5';
const claseInput = 'h-8 md:text-compacto';
</script>

<template>
    <Head :title="proveedor.nombre_comercial" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="proveedor.nombre_comercial"
            :descripcion="proveedor.razon_social ?? undefined"
        >
            <template #default>
                <IndicadorEstado
                    :etiqueta="proveedor.activo ? 'Activo' : 'Inactivo'"
                    :tono="proveedor.activo ? 'exito' : 'neutro'"
                />
            </template>
            <template #acciones>
                <Button
                    v-if="permisos.crearOrden && proveedor.activo"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link
                        :href="
                            ordenCreate({ query: { proveedor: proveedor.id } })
                        "
                    >
                        <FilePlus2 />
                        Nueva orden de compra
                    </Link>
                </Button>
                <Button v-if="permisos.gestionar" as-child size="sm">
                    <Link :href="edit(proveedor.id)">
                        <Pencil />
                        Editar
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <section :class="claseSeccion" aria-labelledby="seccion-datos">
                <h2
                    id="seccion-datos"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Datos generales
                </h2>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-2 lg:grid-cols-4"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">RFC</dt>
                        <dd class="font-mono">{{ proveedor.rfc ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Correo</dt>
                        <dd class="break-all">{{ proveedor.correo ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Teléfono</dt>
                        <dd>{{ proveedor.telefono ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Días de crédito
                        </dt>
                        <dd data-numerico>
                            {{ proveedor.dias_credito ?? '—' }}
                        </dd>
                    </div>
                    <div v-if="proveedor.sitio_web" class="sm:col-span-2">
                        <dt class="text-xs text-muted-foreground">Sitio web</dt>
                        <dd class="break-all">
                            <a
                                :href="proveedor.sitio_web"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="hover:underline"
                                >{{ proveedor.sitio_web }}</a
                            >
                        </dd>
                    </div>
                    <div v-if="proveedor.direccion" class="sm:col-span-2">
                        <dt class="text-xs text-muted-foreground">Dirección</dt>
                        <dd class="whitespace-pre-line">
                            {{ proveedor.direccion }}
                        </dd>
                    </div>
                    <div
                        v-if="proveedor.condiciones_comerciales"
                        class="sm:col-span-2"
                    >
                        <dt class="text-xs text-muted-foreground">
                            Condiciones comerciales
                        </dt>
                        <dd class="whitespace-pre-line">
                            {{ proveedor.condiciones_comerciales }}
                        </dd>
                    </div>
                    <div v-if="proveedor.notas" class="sm:col-span-2">
                        <dt class="text-xs text-muted-foreground">Notas</dt>
                        <dd class="whitespace-pre-line">
                            {{ proveedor.notas }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-contactos">
                <div :class="claseEncabezado">
                    <h2
                        id="seccion-contactos"
                        class="text-compacto font-medium"
                    >
                        Contactos
                    </h2>
                    <Button
                        v-if="permisos.gestionar"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-7"
                        @click="abrirContacto(null)"
                    >
                        <Plus />
                        Agregar contacto
                    </Button>
                </div>
                <DataTable
                    :columnas="columnasContactos"
                    :filas="contactos"
                    etiqueta="Contactos del proveedor"
                    titulo-vacio="Sin contactos registrados"
                >
                    <template #celda-nombre="{ fila }">
                        <span class="font-medium">{{ fila.nombre }}</span>
                        <span
                            v-if="fila.es_principal"
                            class="ml-1 text-xs text-muted-foreground"
                            >Principal</span
                        >
                        <span
                            v-if="fila.puesto"
                            class="block text-xs text-muted-foreground"
                            >{{ fila.puesto }}</span
                        >
                    </template>
                    <template #celda-acciones="{ fila }">
                        <div class="flex justify-end gap-1">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7"
                                @click="abrirContacto(fila)"
                            >
                                Editar
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7 text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                                @click="
                                    pedirEliminacion({
                                        tipo: 'contacto',
                                        id: fila.id,
                                        nombre: fila.nombre,
                                    })
                                "
                            >
                                Eliminar
                            </Button>
                        </div>
                    </template>
                </DataTable>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-articulos">
                <div :class="claseEncabezado">
                    <div>
                        <h2
                            id="seccion-articulos"
                            class="text-compacto font-medium"
                        >
                            Artículos que surte
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            El costo de referencia se actualiza con cada
                            recepción de compra.
                        </p>
                    </div>
                    <Button
                        v-if="permisos.gestionar"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-7"
                        @click="abrirArticulo(null)"
                    >
                        <Plus />
                        Agregar artículo
                    </Button>
                </div>
                <DataTable
                    :columnas="columnasArticulos"
                    :filas="articulos"
                    etiqueta="Artículos que surte el proveedor"
                    titulo-vacio="Sin artículos asignados"
                >
                    <template #celda-nombre="{ fila }">
                        <Link
                            v-if="fila.material_id"
                            :href="materialShow(fila.material_id)"
                            class="hover:underline"
                            >{{ fila.nombre }}</Link
                        >
                        <span v-else>{{ fila.nombre }}</span>
                        <span
                            v-if="fila.es_preferido"
                            class="ml-1 text-xs text-muted-foreground"
                            >Preferido</span
                        >
                        <span
                            v-if="fila.sku"
                            class="block font-mono text-xs text-muted-foreground"
                            >{{ fila.sku }}</span
                        >
                    </template>
                    <template #celda-sku_proveedor="{ fila }">
                        <span class="font-mono text-xs">{{
                            fila.sku_proveedor ?? '—'
                        }}</span>
                    </template>
                    <template #celda-costo_referencia="{ fila }">
                        {{ formatearCostoUnitario(fila.costo_referencia) }}
                        <span class="text-xs text-muted-foreground"
                            >/ {{ fila.unidad }}</span
                        >
                    </template>
                    <template #celda-acciones="{ fila }">
                        <div class="flex justify-end gap-1">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7"
                                @click="abrirArticulo(fila)"
                            >
                                Editar
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7 text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                                @click="
                                    pedirEliminacion({
                                        tipo: 'articulo',
                                        id: fila.id,
                                        nombre: fila.nombre,
                                    })
                                "
                            >
                                Quitar
                            </Button>
                        </div>
                    </template>
                </DataTable>
            </section>

            <section
                v-if="historial"
                :class="claseSeccion"
                aria-labelledby="seccion-historial"
            >
                <div :class="claseEncabezado">
                    <div>
                        <h2
                            id="seccion-historial"
                            class="text-compacto font-medium"
                        >
                            Historial de costos
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Costos reales de adquisición registrados en las
                            recepciones (sin impuestos).
                        </p>
                    </div>
                    <SelectorFiltro
                        :model-value="filtroArticulo"
                        :opciones="opcionesArticuloHistorial"
                        etiqueta="Filtrar historial por artículo"
                        texto-todos="Todos los artículos"
                        @update:model-value="filtrarHistorial"
                    />
                </div>
                <DataTable
                    :columnas="columnasHistorial"
                    :filas="historial.data"
                    etiqueta="Historial de costos de compra"
                >
                    <template #celda-orden_folio="{ fila }">
                        <Link
                            :href="ordenShow(fila.orden_id)"
                            class="font-mono text-xs hover:underline"
                            >{{ fila.orden_folio }}</Link
                        >
                        <span class="text-xs text-muted-foreground"> · </span>
                        <Link
                            :href="recepcionShow(fila.recepcion_id)"
                            class="font-mono text-xs hover:underline"
                            >{{ fila.recepcion_folio }}</Link
                        >
                    </template>
                    <template #celda-cantidad="{ fila }">
                        {{ formatearCantidad(fila.cantidad) }}
                    </template>
                    <template #celda-costo_unitario="{ fila }">
                        {{ formatearCostoUnitario(fila.costo_unitario) }}
                    </template>
                    <template #vacio>
                        <EstadoVacio
                            :icono="Receipt"
                            titulo="Sin recepciones registradas"
                            descripcion="Los costos aparecerán cuando se reciban órdenes de compra de este proveedor."
                        />
                    </template>
                </DataTable>
                <Paginacion :paginador="historial" />
            </section>

            <section
                v-if="ordenes"
                :class="claseSeccion"
                aria-labelledby="seccion-ordenes"
            >
                <div :class="claseEncabezado">
                    <h2 id="seccion-ordenes" class="text-compacto font-medium">
                        Órdenes de compra recientes
                    </h2>
                </div>
                <DataTable
                    :columnas="columnasOrdenes"
                    :filas="ordenes"
                    etiqueta="Órdenes de compra recientes"
                    titulo-vacio="Sin órdenes de compra"
                >
                    <template #celda-folio="{ fila }">
                        <Link
                            :href="ordenShow(fila.id)"
                            class="font-mono hover:underline"
                            >{{ fila.folio }}</Link
                        >
                    </template>
                    <template #celda-estado="{ fila }">
                        <IndicadorEstado
                            :etiqueta="fila.estado_etiqueta"
                            :tono="tonoEstadoOrden(fila.estado)"
                        />
                    </template>
                    <template #celda-total_centavos="{ fila }">
                        {{ formatearCentavos(fila.total_centavos) }}
                    </template>
                </DataTable>
            </section>

            <div v-if="permisos.gestionar && proveedor.activo">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                    @click="pedirEliminacion({ tipo: 'proveedor' })"
                >
                    Eliminar proveedor
                </Button>
            </div>
        </div>

        <Dialog v-model:open="dialogoContacto">
            <DialogContent class="gap-5 sm:max-w-lg">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">
                        {{
                            contactoEditando
                                ? 'Editar contacto'
                                : 'Agregar contacto'
                        }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        Solo hay un contacto principal por proveedor.
                    </DialogDescription>
                </DialogHeader>
                <form
                    id="formulario-contacto"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardarContacto"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre"
                        :error="formularioContacto.errors.nombre"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formularioContacto.nombre"
                            maxlength="120"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Puesto"
                        :error="formularioContacto.errors.puesto"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioContacto.puesto"
                            maxlength="100"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Correo"
                        :error="formularioContacto.errors.correo"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioContacto.correo"
                            type="email"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Teléfono"
                        :error="formularioContacto.errors.telefono"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioContacto.telefono"
                            type="tel"
                            maxlength="30"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <label
                        class="flex items-center justify-between gap-3 text-compacto sm:col-span-2"
                    >
                        <span>Contacto principal</span>
                        <Switch v-model="formularioContacto.es_principal" />
                    </label>
                </form>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="formularioContacto.processing"
                        @click="dialogoContacto = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="formulario-contacto"
                        size="sm"
                        :disabled="formularioContacto.processing"
                    >
                        <Spinner v-if="formularioContacto.processing" />
                        Guardar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="dialogoArticulo">
            <DialogContent class="gap-5 sm:max-w-lg">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">
                        {{
                            editandoArticulo
                                ? 'Editar artículo del proveedor'
                                : 'Agregar artículo que surte'
                        }}
                    </DialogTitle>
                    <DialogDescription class="text-compacto">
                        El costo de referencia se captura en pesos por unidad
                        del artículo, sin impuestos.
                    </DialogDescription>
                </DialogHeader>
                <form
                    id="formulario-articulo"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardarArticulo"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Artículo"
                        :error="
                            formularioArticulo.errors.articulo_inventario_id
                        "
                        requerido
                        class="sm:col-span-2"
                    >
                        <SelectorArticulo
                            :id="id"
                            :model-value="articuloSeleccionado"
                            :invalido="invalido"
                            :described-by="describedBy"
                            :deshabilitado="editandoArticulo"
                            :excluir="
                                editandoArticulo
                                    ? []
                                    : articulos.map((articulo) => articulo.id)
                            "
                            @update:model-value="alElegirArticulo"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="SKU del proveedor"
                        :error="formularioArticulo.errors.sku_proveedor"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioArticulo.sku_proveedor"
                            maxlength="80"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'font-mono']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Costo de referencia (pesos)"
                        :error="formularioArticulo.errors.costo_referencia"
                        :ayuda="
                            articuloSeleccionado
                                ? `Por ${articuloSeleccionado.unidad}.`
                                : undefined
                        "
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioArticulo.costo_referencia"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Días de entrega"
                        :error="formularioArticulo.errors.dias_entrega"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioArticulo.dias_entrega"
                            inputmode="numeric"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <label
                        class="flex items-center justify-between gap-3 self-end text-compacto"
                    >
                        <span>Proveedor preferido</span>
                        <Switch v-model="formularioArticulo.es_preferido" />
                    </label>
                </form>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="formularioArticulo.processing"
                        @click="dialogoArticulo = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="formulario-articulo"
                        size="sm"
                        :disabled="formularioArticulo.processing"
                    >
                        <Spinner v-if="formularioArticulo.processing" />
                        Guardar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <DialogoConfirmacion
            v-model:open="dialogoEliminar"
            :titulo="textoEliminacion.titulo"
            :descripcion="textoEliminacion.descripcion"
            texto-confirmar="Confirmar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
