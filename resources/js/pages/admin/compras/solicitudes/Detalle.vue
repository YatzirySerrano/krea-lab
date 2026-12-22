<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Check,
    ClipboardList,
    FilePlus,
    Pencil,
    Scale,
    Send,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { tonoEstadoCotizacion } from '@/components/compras/estadoCotizacion';
import { tonoEstadoSolicitud } from '@/components/compras/estadoSolicitud';
import {
    formatearCantidad,
    formatearCentavos,
} from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import {
    create as cotizacionCreate,
    show as cotizacionShow,
} from '@/routes/admin/compras/cotizaciones';
import { show as ordenShow } from '@/routes/admin/compras/ordenes';
import {
    aprobar as rutaAprobar,
    comparativo,
    convertir as rutaConvertir,
    edit,
    enviar as rutaEnviar,
    index,
    rechazar as rutaRechazar,
    show,
} from '@/routes/admin/compras/solicitudes';
import { show as materialShow } from '@/routes/admin/inventario/materiales';
import type { BreadcrumbItem, ColumnaTabla, OpcionSelector } from '@/types';
import type {
    CotizacionDeSolicitud,
    LineaSolicitudCompraDetalle,
    SolicitudCompraResumen,
} from '@/types/compras';

const props = defineProps<{
    verPrecios: boolean;
    solicitud: SolicitudCompraResumen;
    lineas: LineaSolicitudCompraDetalle[];
    ordenes: { id: number; folio: string; estado_etiqueta: string }[];
    cotizaciones: CotizacionDeSolicitud[];
    proveedores: OpcionSelector[];
    fechaHoy: string;
    permisos: {
        editar: boolean;
        enviar: boolean;
        aprobar: boolean;
        convertir: boolean;
        cotizar: boolean;
        comparar: boolean;
    };
}>();

defineOptions({
    layout: (paginaProps: { solicitud: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Solicitudes de compra', href: index() },
            {
                title: paginaProps.solicitud.folio,
                href: show(paginaProps.solicitud.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

const columnasLineas: ColumnaTabla[] = [
    { clave: 'descripcion', titulo: 'Artículo' },
    { clave: 'cantidad', titulo: 'Cantidad', alineacion: 'derecha' },
    { clave: 'notas', titulo: 'Notas', ocultarEnMovil: true },
];

const columnasCotizaciones = computed<ColumnaTabla[]>(() => [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'proveedor', titulo: 'Proveedor' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'vigente_hasta', titulo: 'Vigencia', ocultarEnMovil: true },
    ...(props.verPrecios
        ? [
              {
                  clave: 'total_centavos',
                  titulo: 'Total',
                  alineacion: 'derecha',
              } satisfies ColumnaTabla,
          ]
        : []),
]);

const columnasOrdenes: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'estado_etiqueta', titulo: 'Estado' },
];

const hayAcciones = computed(() =>
    Object.values(props.permisos).some((permitido) => permitido),
);

/* Envío y aprobación */
const dialogoEnviar = ref(false);
const dialogoAprobar = ref(false);
const procesando = ref(false);

function visitar(
    ruta: ReturnType<typeof rutaEnviar>,
    alTerminar: () => void,
): void {
    router.visit(ruta, {
        preserveScroll: true,
        onStart: () => {
            procesando.value = true;
        },
        onFinish: () => {
            procesando.value = false;
            alTerminar();
        },
    });
}

function enviar(): void {
    visitar(rutaEnviar(props.solicitud.id), () => {
        dialogoEnviar.value = false;
    });
}

function aprobar(): void {
    visitar(rutaAprobar(props.solicitud.id), () => {
        dialogoAprobar.value = false;
    });
}

/* Rechazo */
const dialogoRechazar = ref(false);
const formularioRechazo = useForm({ motivo: '' });

function abrirRechazo(): void {
    formularioRechazo.reset();
    formularioRechazo.clearErrors();
    dialogoRechazar.value = true;
}

function rechazar(): void {
    formularioRechazo.submit(rutaRechazar(props.solicitud.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoRechazar.value = false;
        },
    });
}

/* Conversión en orden de compra */
const dialogoConvertir = ref(false);
const formularioConversion = useForm({
    proveedor_id: '',
    fecha_emision: props.fechaHoy,
});

function abrirConversion(): void {
    formularioConversion.reset();
    formularioConversion.clearErrors();
    dialogoConvertir.value = true;
}

function convertir(): void {
    formularioConversion.submit(rutaConvertir(props.solicitud.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoConvertir.value = false;
        },
    });
}

const page = usePage();
const errorAccion = computed(() => {
    const errores = page.props.errors as Record<string, string | undefined>;

    return errores.estado ?? errores.solicitud ?? errores.lineas;
});

const errorConversion = computed(
    () =>
        (formularioConversion.errors as Record<string, string | undefined>)
            .estado,
);

const claseSeccion = 'rounded-md border bg-surface';
</script>

<template>
    <Head :title="`Solicitud ${solicitud.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="`Solicitud de compra ${solicitud.folio}`">
            <template #default>
                <div class="flex flex-wrap items-center gap-3">
                    <IndicadorEstado
                        :etiqueta="solicitud.estado_etiqueta"
                        :tono="tonoEstadoSolicitud(solicitud.estado)"
                    />
                    <span class="text-compacto text-muted-foreground">{{
                        solicitud.almacen
                    }}</span>
                </div>
            </template>
            <template v-if="hayAcciones" #acciones>
                <Button
                    v-if="permisos.aprobar"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                    @click="abrirRechazo"
                >
                    Rechazar
                </Button>
                <Button
                    v-if="permisos.editar"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link :href="edit(solicitud.id)">
                        <Pencil />
                        Editar
                    </Link>
                </Button>
                <Button
                    v-if="permisos.comparar"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link :href="comparativo(solicitud.id)">
                        <Scale />
                        Ver comparativo
                    </Link>
                </Button>
                <Button
                    v-if="permisos.cotizar"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link
                        :href="
                            cotizacionCreate({
                                query: { solicitud: solicitud.id },
                            })
                        "
                    >
                        <FilePlus />
                        Registrar cotización
                    </Link>
                </Button>
                <Button
                    v-if="permisos.enviar"
                    type="button"
                    size="sm"
                    @click="dialogoEnviar = true"
                >
                    <Send />
                    Enviar a aprobación
                </Button>
                <Button
                    v-if="permisos.aprobar"
                    type="button"
                    size="sm"
                    @click="dialogoAprobar = true"
                >
                    <Check />
                    Aprobar
                </Button>
                <Button
                    v-if="permisos.convertir"
                    type="button"
                    size="sm"
                    @click="abrirConversion"
                >
                    <ClipboardList />
                    Convertir en orden
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso v-if="errorAccion" tono="peligro">
                {{ errorAccion }}
            </Aviso>
            <Aviso
                v-if="
                    solicitud.estado === 'rechazada' && solicitud.motivo_rechazo
                "
                tono="peligro"
                titulo="Solicitud rechazada"
            >
                {{ solicitud.motivo_rechazo }}
            </Aviso>
            <Aviso
                v-if="
                    solicitud.estado === 'aprobada' &&
                    !permisos.convertir &&
                    cotizaciones.some((c) => c.estado === 'seleccionada')
                "
                tono="info"
            >
                Hay una cotización seleccionada como ganadora. La orden de
                compra se genera desde esa cotización.
            </Aviso>

            <section :class="claseSeccion" aria-labelledby="seccion-datos">
                <h2
                    id="seccion-datos"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Datos de la solicitud
                </h2>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-6"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Requerida para
                        </dt>
                        <dd>{{ solicitud.fecha_requerida ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Solicitó</dt>
                        <dd>{{ solicitud.solicitante ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Registrada
                        </dt>
                        <dd>{{ solicitud.creada ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Enviada</dt>
                        <dd>{{ solicitud.enviada ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Revisó</dt>
                        <dd>{{ solicitud.revisor ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Revisada</dt>
                        <dd>{{ solicitud.revisada ?? '—' }}</dd>
                    </div>
                    <div
                        v-if="solicitud.justificacion"
                        class="sm:col-span-3 lg:col-span-6"
                    >
                        <dt class="text-xs text-muted-foreground">
                            Justificación
                        </dt>
                        <dd class="whitespace-pre-line">
                            {{ solicitud.justificacion }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-lineas">
                <h2
                    id="seccion-lineas"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Artículos solicitados
                </h2>
                <DataTable
                    :columnas="columnasLineas"
                    :filas="lineas"
                    etiqueta="Artículos de la solicitud"
                    titulo-vacio="La solicitud no tiene artículos"
                >
                    <template #celda-descripcion="{ fila }">
                        <div class="min-w-0">
                            <Link
                                v-if="fila.material_id"
                                :href="materialShow(fila.material_id)"
                                class="hover:underline"
                                >{{ fila.descripcion }}</Link
                            >
                            <span v-else>{{ fila.descripcion }}</span>
                            <span
                                v-if="fila.sku"
                                class="block font-mono text-xs text-muted-foreground"
                                >{{ fila.sku }}</span
                            >
                        </div>
                    </template>
                    <template #celda-cantidad="{ fila }">
                        {{ formatearCantidad(fila.cantidad) }}
                        <span class="text-xs text-muted-foreground">{{
                            fila.unidad
                        }}</span>
                    </template>
                    <template #celda-notas="{ fila }">
                        {{ fila.notas ?? '—' }}
                    </template>
                </DataTable>
            </section>

            <section
                :class="claseSeccion"
                aria-labelledby="seccion-cotizaciones"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
                >
                    <h2
                        id="seccion-cotizaciones"
                        class="text-compacto font-medium"
                    >
                        Cotizaciones
                    </h2>
                    <p
                        v-if="!verPrecios && cotizaciones.length > 0"
                        class="text-xs text-muted-foreground"
                    >
                        Los importes requieren permiso para ver precios de
                        adquisición.
                    </p>
                </div>
                <DataTable
                    :columnas="columnasCotizaciones"
                    :filas="cotizaciones"
                    etiqueta="Cotizaciones de la solicitud"
                    titulo-vacio="Sin cotizaciones"
                    descripcion-vacia="Las cotizaciones de proveedores registradas para esta solicitud aparecerán aquí."
                >
                    <template #celda-folio="{ fila }">
                        <Link
                            :href="cotizacionShow(fila.id)"
                            class="font-mono hover:underline"
                            >{{ fila.folio }}</Link
                        >
                    </template>
                    <template #celda-estado="{ fila }">
                        <IndicadorEstado
                            :etiqueta="fila.estado_etiqueta"
                            :tono="tonoEstadoCotizacion(fila.estado)"
                        />
                    </template>
                    <template #celda-vigente_hasta="{ fila }">
                        <span
                            :class="
                                fila.vigente ? '' : 'text-danger-foreground'
                            "
                            >{{ fila.vigente_hasta ?? 'Sin fecha límite'
                            }}{{ fila.vigente ? '' : ' (vencida)' }}</span
                        >
                    </template>
                    <template #celda-total_centavos="{ fila }">
                        {{ formatearCentavos(fila.total_centavos) }}
                    </template>
                </DataTable>
            </section>

            <section
                v-if="ordenes.length > 0"
                :class="claseSeccion"
                aria-labelledby="seccion-ordenes"
            >
                <h2
                    id="seccion-ordenes"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Órdenes de compra generadas
                </h2>
                <DataTable
                    :columnas="columnasOrdenes"
                    :filas="ordenes"
                    etiqueta="Órdenes generadas desde la solicitud"
                >
                    <template #celda-folio="{ fila }">
                        <Link
                            :href="ordenShow(fila.id)"
                            class="font-mono hover:underline"
                            >{{ fila.folio }}</Link
                        >
                    </template>
                </DataTable>
            </section>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoEnviar"
            titulo="¿Enviar la solicitud a aprobación?"
            descripcion="Ya no podrá editarse. Quien tenga permiso de aprobación podrá aprobarla o rechazarla."
            texto-confirmar="Enviar a aprobación"
            :procesando="procesando"
            @confirmar="enviar"
        />

        <DialogoConfirmacion
            v-model:open="dialogoAprobar"
            titulo="¿Aprobar la solicitud?"
            descripcion="Una vez aprobada podrá convertirse en orden de compra o generarse la orden desde la cotización ganadora."
            texto-confirmar="Aprobar"
            :procesando="procesando"
            @confirmar="aprobar"
        />

        <DialogoConfirmacion
            v-model:open="dialogoRechazar"
            titulo="¿Rechazar la solicitud?"
            descripcion="El rechazo no se puede deshacer. Indica el motivo para quien la solicitó."
            texto-confirmar="Rechazar"
            texto-cancelar="Volver"
            tono="peligro"
            :procesando="formularioRechazo.processing"
            @confirmar="rechazar"
        >
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Motivo"
                :error="formularioRechazo.errors.motivo"
                requerido
            >
                <Textarea
                    :id="id"
                    v-model="formularioRechazo.motivo"
                    rows="3"
                    maxlength="500"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    class="md:text-compacto"
                />
            </CampoFormulario>
        </DialogoConfirmacion>

        <DialogoConfirmacion
            v-model:open="dialogoConvertir"
            titulo="Convertir en orden de compra"
            descripcion="Se creará una orden en borrador con estos artículos y cantidades. Los costos se proponen con el costo de referencia del proveedor y deben revisarse en la orden antes de enviarla."
            texto-confirmar="Crear orden"
            :procesando="formularioConversion.processing"
            @confirmar="convertir"
        >
            <div class="grid gap-4">
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Proveedor"
                    :error="formularioConversion.errors.proveedor_id"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formularioConversion.proveedor_id"
                        :opciones="proveedores"
                        etiqueta="Proveedor"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Fecha de emisión"
                    :error="formularioConversion.errors.fecha_emision"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formularioConversion.fecha_emision"
                        type="date"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="h-8 md:text-compacto"
                    />
                </CampoFormulario>
                <p
                    v-if="errorConversion"
                    class="text-xs text-danger-foreground"
                >
                    {{ errorConversion }}
                </p>
            </div>
        </DialogoConfirmacion>
    </div>
</template>
