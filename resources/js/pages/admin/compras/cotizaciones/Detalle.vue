<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ClipboardList, Download, Pencil, Scale, Trophy } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { tonoEstadoCotizacion } from '@/components/compras/estadoCotizacion';
import {
    formatearCantidad,
    formatearCentavos,
    formatearCostoUnitario,
} from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    archivo as rutaArchivo,
    edit,
    index,
    orden as rutaOrden,
    seleccionar as rutaSeleccionar,
    show,
} from '@/routes/admin/compras/cotizaciones';
import { show as ordenShow } from '@/routes/admin/compras/ordenes';
import {
    comparativo,
    show as solicitudShow,
} from '@/routes/admin/compras/solicitudes';
import { show as materialShow } from '@/routes/admin/inventario/materiales';
import type { BreadcrumbItem, ColumnaTabla, OpcionSelector } from '@/types';
import type {
    CotizacionProveedorEncabezado,
    LineaCotizacionDetalle,
} from '@/types/compras';
import type { OpcionSelectorAlmacen } from '@/types/inventario';

const props = defineProps<{
    verPrecios: boolean;
    cotizacion: CotizacionProveedorEncabezado & {
        condiciones: string | null;
        registrador: string | null;
        registrada: string | null;
        seleccionada: string | null;
        archivo: { nombre: string | null; tamano_bytes: number | null } | null;
    };
    lineas: LineaCotizacionDetalle[];
    almacenes: OpcionSelectorAlmacen[];
    fechaHoy: string;
    permisos: {
        editar: boolean;
        seleccionar: boolean;
        generarOrden: boolean;
        comparar: boolean;
    };
}>();

defineOptions({
    layout: (paginaProps: { cotizacion: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Cotizaciones de proveedor', href: index() },
            {
                title: paginaProps.cotizacion.folio,
                href: show(paginaProps.cotizacion.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

const columnasLineas = computed<ColumnaTabla[]>(() => [
    { clave: 'descripcion', titulo: 'Artículo' },
    { clave: 'cantidad', titulo: 'Cantidad', alineacion: 'derecha' },
    ...(props.verPrecios
        ? ([
              {
                  clave: 'costo_unitario',
                  titulo: 'Precio unitario',
                  alineacion: 'derecha',
              },
              {
                  clave: 'tasa_impuesto',
                  titulo: 'Impuesto',
                  alineacion: 'derecha',
                  ocultarEnMovil: true,
              },
              {
                  clave: 'subtotal_centavos',
                  titulo: 'Subtotal',
                  alineacion: 'derecha',
              },
          ] satisfies ColumnaTabla[])
        : []),
]);

function porcentaje(tasa: string): string {
    const valor = Number(tasa) * 100;

    return valor === 0
        ? '—'
        : `${new Intl.NumberFormat('es-MX', { maximumFractionDigits: 4 }).format(valor)} %`;
}

function tamanoLegible(bytes: number | null): string {
    if (bytes === null) {
        return '';
    }

    const formato = new Intl.NumberFormat('es-MX', {
        maximumFractionDigits: 1,
    });

    return bytes >= 1024 * 1024
        ? `${formato.format(bytes / (1024 * 1024))} MB`
        : `${formato.format(bytes / 1024)} KB`;
}

const hayAcciones = computed(() =>
    Object.values(props.permisos).some((permitido) => permitido),
);

/* Selección como ganadora */
const dialogoSeleccionar = ref(false);
const seleccionando = ref(false);

function seleccionar(): void {
    router.visit(rutaSeleccionar(props.cotizacion.id), {
        preserveScroll: true,
        onStart: () => {
            seleccionando.value = true;
        },
        onFinish: () => {
            seleccionando.value = false;
            dialogoSeleccionar.value = false;
        },
    });
}

/* Generación de la orden de compra */
const dialogoOrden = ref(false);
const formularioOrden = useForm({
    almacen_id: '',
    fecha_emision: props.fechaHoy,
});

const opcionesAlmacen = computed<OpcionSelector[]>(() =>
    props.almacenes.map(({ valor, etiqueta }) => ({ valor, etiqueta })),
);

function abrirOrden(): void {
    formularioOrden.reset();
    formularioOrden.clearErrors();
    formularioOrden.almacen_id =
        props.almacenes.find((almacen) => almacen.es_predeterminado)?.valor ??
        '';
    dialogoOrden.value = true;
}

function generarOrden(): void {
    formularioOrden
        .transform((datos) => ({
            fecha_emision: datos.fecha_emision,
            ...(props.cotizacion.solicitud === null
                ? { almacen_id: datos.almacen_id }
                : {}),
        }))
        .submit(rutaOrden(props.cotizacion.id), {
            preserveScroll: true,
            onSuccess: () => {
                dialogoOrden.value = false;
            },
        });
}

const errorOrden = computed(
    () => (formularioOrden.errors as Record<string, string | undefined>).estado,
);

const page = usePage();
const errorAccion = computed(() => {
    const errores = page.props.errors as Record<string, string | undefined>;

    return errores.estado ?? errores.vigente_hasta ?? errores.lineas;
});

const claseSeccion = 'rounded-md border bg-surface';
</script>

<template>
    <Head :title="`Cotización ${cotizacion.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="`Cotización ${cotizacion.folio}`">
            <template #default>
                <div class="flex flex-wrap items-center gap-3">
                    <IndicadorEstado
                        :etiqueta="cotizacion.estado_etiqueta"
                        :tono="tonoEstadoCotizacion(cotizacion.estado)"
                    />
                    <span class="text-compacto text-muted-foreground">{{
                        cotizacion.proveedor
                    }}</span>
                    <span
                        v-if="!cotizacion.vigente"
                        class="text-compacto text-danger-foreground"
                        >Vencida</span
                    >
                </div>
            </template>
            <template v-if="hayAcciones" #acciones>
                <Button
                    v-if="permisos.editar"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link :href="edit(cotizacion.id)">
                        <Pencil />
                        Editar
                    </Link>
                </Button>
                <Button
                    v-if="permisos.comparar && cotizacion.solicitud"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link :href="comparativo(cotizacion.solicitud.id)">
                        <Scale />
                        Ver comparativo
                    </Link>
                </Button>
                <Button
                    v-if="permisos.seleccionar"
                    type="button"
                    size="sm"
                    @click="dialogoSeleccionar = true"
                >
                    <Trophy />
                    Seleccionar como ganadora
                </Button>
                <Button
                    v-if="permisos.generarOrden"
                    type="button"
                    size="sm"
                    @click="abrirOrden"
                >
                    <ClipboardList />
                    Generar orden de compra
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso v-if="errorAccion" tono="peligro">
                {{ errorAccion }}
            </Aviso>
            <Aviso v-if="!verPrecios" tono="info">
                Los precios de esta cotización requieren permiso para ver
                precios de adquisición.
            </Aviso>
            <Aviso
                v-if="
                    cotizacion.estado === 'seleccionada' &&
                    !permisos.generarOrden &&
                    cotizacion.solicitud
                "
                tono="info"
            >
                La orden de compra se podrá generar cuando la solicitud
                {{ cotizacion.solicitud.folio }} esté aprobada.
            </Aviso>

            <section :class="claseSeccion" aria-labelledby="seccion-datos">
                <h2
                    id="seccion-datos"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Datos de la cotización
                </h2>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-6"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">Fecha</dt>
                        <dd>{{ cotizacion.fecha_cotizacion }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Vigente hasta
                        </dt>
                        <dd
                            :class="
                                cotizacion.vigente
                                    ? ''
                                    : 'text-danger-foreground'
                            "
                        >
                            {{ cotizacion.vigente_hasta ?? 'Sin fecha límite' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Días de entrega
                        </dt>
                        <dd>{{ cotizacion.dias_entrega ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Referencia del proveedor
                        </dt>
                        <dd>{{ cotizacion.referencia_proveedor ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Solicitud</dt>
                        <dd>
                            <Link
                                v-if="cotizacion.solicitud"
                                :href="solicitudShow(cotizacion.solicitud.id)"
                                class="font-mono hover:underline"
                                >{{ cotizacion.solicitud.folio }}</Link
                            >
                            <span v-else>—</span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Orden de compra
                        </dt>
                        <dd>
                            <Link
                                v-if="cotizacion.orden"
                                :href="ordenShow(cotizacion.orden.id)"
                                class="font-mono hover:underline"
                                >{{ cotizacion.orden.folio }}</Link
                            >
                            <span v-else>—</span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Registró</dt>
                        <dd>{{ cotizacion.registrador ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Registrada
                        </dt>
                        <dd>{{ cotizacion.registrada ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Seleccionada
                        </dt>
                        <dd>{{ cotizacion.seleccionada ?? '—' }}</dd>
                    </div>
                    <div class="sm:col-span-3">
                        <dt class="text-xs text-muted-foreground">Archivo</dt>
                        <dd>
                            <a
                                v-if="cotizacion.archivo && verPrecios"
                                :href="rutaArchivo.url(cotizacion.id)"
                                class="inline-flex items-center gap-1.5 hover:underline"
                            >
                                <Download class="size-3.5" aria-hidden="true" />
                                {{ cotizacion.archivo.nombre ?? 'Descargar' }}
                                <span
                                    v-if="cotizacion.archivo.tamano_bytes"
                                    class="text-xs text-muted-foreground"
                                    >({{
                                        tamanoLegible(
                                            cotizacion.archivo.tamano_bytes,
                                        )
                                    }})</span
                                >
                            </a>
                            <span v-else-if="cotizacion.archivo"
                                >Adjunto disponible solo con permiso para ver
                                precios de compra</span
                            >
                            <span v-else>Sin archivo</span>
                        </dd>
                    </div>
                    <div
                        v-if="cotizacion.condiciones"
                        class="sm:col-span-3 lg:col-span-6"
                    >
                        <dt class="text-xs text-muted-foreground">
                            Condiciones
                        </dt>
                        <dd class="whitespace-pre-line">
                            {{ cotizacion.condiciones }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-lineas">
                <h2
                    id="seccion-lineas"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Precios ofertados
                </h2>
                <DataTable
                    :columnas="columnasLineas"
                    :filas="lineas"
                    etiqueta="Líneas de la cotización"
                    titulo-vacio="La cotización no tiene líneas"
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
                    <template #celda-costo_unitario="{ fila }">
                        {{ formatearCostoUnitario(fila.costo_unitario) }}
                    </template>
                    <template #celda-tasa_impuesto="{ fila }">
                        {{ porcentaje(fila.tasa_impuesto) }}
                    </template>
                    <template #celda-subtotal_centavos="{ fila }">
                        {{ formatearCentavos(fila.subtotal_centavos) }}
                    </template>
                </DataTable>
                <dl
                    v-if="verPrecios"
                    class="flex flex-col items-end gap-1 border-t px-4 py-3 text-compacto"
                    aria-label="Totales de la cotización"
                >
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Subtotal</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{
                                formatearCentavos(cotizacion.subtotal_centavos)
                            }}
                        </dd>
                    </div>
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Impuestos</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{
                                formatearCentavos(cotizacion.impuestos_centavos)
                            }}
                        </dd>
                    </div>
                    <div class="flex gap-6 font-medium">
                        <dt>Total</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(cotizacion.total_centavos) }}
                        </dd>
                    </div>
                </dl>
            </section>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoSeleccionar"
            titulo="¿Seleccionar como ganadora?"
            :descripcion="
                cotizacion.solicitud
                    ? `Las demás cotizaciones de la solicitud ${cotizacion.solicitud.folio} quedarán descartadas. Después podrás generar la orden de compra con estos precios.`
                    : 'Después podrás generar la orden de compra con estos precios.'
            "
            texto-confirmar="Seleccionar"
            :procesando="seleccionando"
            @confirmar="seleccionar"
        />

        <DialogoConfirmacion
            v-model:open="dialogoOrden"
            titulo="Generar orden de compra"
            descripcion="Se creará una orden en borrador con el proveedor, artículos, cantidades y precios de esta cotización."
            texto-confirmar="Generar orden"
            :procesando="formularioOrden.processing"
            @confirmar="generarOrden"
        >
            <div class="grid gap-4">
                <CampoFormulario
                    v-if="cotizacion.solicitud === null"
                    v-slot="{ id }"
                    etiqueta="Almacén de entrega"
                    :error="formularioOrden.errors.almacen_id"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formularioOrden.almacen_id"
                        :opciones="opcionesAlmacen"
                        etiqueta="Almacén de entrega"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Fecha de emisión"
                    :error="formularioOrden.errors.fecha_emision"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formularioOrden.fecha_emision"
                        type="date"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="h-8 md:text-compacto"
                    />
                </CampoFormulario>
                <p v-if="errorOrden" class="text-xs text-danger-foreground">
                    {{ errorOrden }}
                </p>
            </div>
        </DialogoConfirmacion>
    </div>
</template>
