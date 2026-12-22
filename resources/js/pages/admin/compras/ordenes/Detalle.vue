<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { PackageCheck, Pencil, Send } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { tonoEstadoOrden } from '@/components/compras/estadoOrden';
import {
    formatearCantidad,
    formatearCentavos,
    formatearCostoUnitario,
} from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import {
    cancelar as rutaCancelar,
    edit,
    enviar as rutaEnviar,
    index,
    show,
} from '@/routes/admin/compras/ordenes';
import { show as cotizacionShow } from '@/routes/admin/compras/cotizaciones';
import {
    create as recepcionCreate,
    show as recepcionShow,
} from '@/routes/admin/compras/recepciones';
import { show as solicitudShow } from '@/routes/admin/compras/solicitudes';
import { show as materialShow } from '@/routes/admin/inventario/materiales';
import type { BreadcrumbItem, ColumnaTabla } from '@/types';
import type {
    LineaOrdenCompraDetalle,
    OrdenCompraResumen,
    RecepcionResumen,
    ReferenciaFolio,
} from '@/types/compras';

const props = defineProps<{
    orden: OrdenCompraResumen & {
        creador: string | null;
        creada: string | null;
        solicitud: ReferenciaFolio | null;
        cotizacion: ReferenciaFolio | null;
    };
    lineas: LineaOrdenCompraDetalle[];
    recepciones: RecepcionResumen[];
    permisos: {
        editar: boolean;
        enviar: boolean;
        cancelar: boolean;
        recibir: boolean;
    };
}>();

defineOptions({
    layout: (paginaProps: { orden: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Órdenes de compra', href: index() },
            {
                title: paginaProps.orden.folio,
                href: show(paginaProps.orden.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

const columnasLineas: ColumnaTabla[] = [
    { clave: 'descripcion', titulo: 'Artículo' },
    { clave: 'cantidad', titulo: 'Cantidad', alineacion: 'derecha' },
    { clave: 'cantidad_recibida', titulo: 'Recibido', alineacion: 'derecha' },
    { clave: 'pendiente', titulo: 'Pendiente', alineacion: 'derecha' },
    {
        clave: 'costo_unitario',
        titulo: 'Costo unitario',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'tasa_impuesto',
        titulo: 'Impuesto',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'subtotal_centavos', titulo: 'Subtotal', alineacion: 'derecha' },
];

const columnasRecepciones: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'almacen', titulo: 'Almacén', ocultarEnMovil: true },
    { clave: 'receptor', titulo: 'Recibió', ocultarEnMovil: true },
    { clave: 'lineas', titulo: 'Líneas', alineacion: 'derecha' },
];

function porcentaje(tasa: string): string {
    const valor = Number(tasa) * 100;

    return valor === 0
        ? '—'
        : `${new Intl.NumberFormat('es-MX', { maximumFractionDigits: 4 }).format(valor)} %`;
}

const dialogoEnviar = ref(false);
const enviando = ref(false);

function enviar(): void {
    router.visit(rutaEnviar(props.orden.id), {
        preserveScroll: true,
        onStart: () => {
            enviando.value = true;
        },
        onFinish: () => {
            enviando.value = false;
            dialogoEnviar.value = false;
        },
    });
}

const dialogoCancelar = ref(false);
const formularioCancelar = useForm({ motivo: '' });

function abrirCancelar(): void {
    formularioCancelar.reset();
    formularioCancelar.clearErrors();
    dialogoCancelar.value = true;
}

function cancelarOrden(): void {
    formularioCancelar.submit(rutaCancelar(props.orden.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoCancelar.value = false;
        },
    });
}

const page = usePage();
const errorAccion = computed(() => {
    const errores = page.props.errors as Record<string, string | undefined>;

    return errores.estado ?? errores.lineas;
});

const claseSeccion = 'rounded-md border bg-surface';
</script>

<template>
    <Head :title="`Orden ${orden.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="`Orden de compra ${orden.folio}`">
            <template #default>
                <div class="flex flex-wrap items-center gap-3">
                    <IndicadorEstado
                        :etiqueta="orden.estado_etiqueta"
                        :tono="tonoEstadoOrden(orden.estado)"
                    />
                    <span class="text-compacto text-muted-foreground">{{
                        orden.proveedor
                    }}</span>
                </div>
            </template>
            <template #acciones>
                <Button
                    v-if="permisos.cancelar"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                    @click="abrirCancelar"
                >
                    Cancelar orden
                </Button>
                <Button
                    v-if="permisos.editar"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link :href="edit(orden.id)">
                        <Pencil />
                        Editar
                    </Link>
                </Button>
                <Button
                    v-if="permisos.enviar"
                    type="button"
                    size="sm"
                    @click="dialogoEnviar = true"
                >
                    <Send />
                    Marcar como enviada
                </Button>
                <Button v-if="permisos.recibir" as-child size="sm">
                    <Link :href="recepcionCreate(orden.id)">
                        <PackageCheck />
                        Registrar recepción
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso v-if="errorAccion" tono="peligro">
                {{ errorAccion }}
            </Aviso>
            <Aviso
                v-if="orden.estado === 'cancelada' && orden.motivo_cancelacion"
                tono="peligro"
                titulo="Orden cancelada"
            >
                {{ orden.motivo_cancelacion }}
            </Aviso>

            <section :class="claseSeccion" aria-labelledby="seccion-datos">
                <h2
                    id="seccion-datos"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Datos de la orden
                </h2>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-6"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">Emisión</dt>
                        <dd>{{ orden.fecha_emision }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Entrega esperada
                        </dt>
                        <dd>{{ orden.fecha_esperada ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Almacén</dt>
                        <dd>{{ orden.almacen }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Elaboró</dt>
                        <dd>{{ orden.creador ?? '—' }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-muted-foreground">
                            Registrada
                        </dt>
                        <dd>{{ orden.creada ?? '—' }}</dd>
                    </div>
                    <div v-if="orden.solicitud">
                        <dt class="text-xs text-muted-foreground">Solicitud</dt>
                        <dd>
                            <Link
                                :href="solicitudShow(orden.solicitud.id)"
                                class="font-mono hover:underline"
                                >{{ orden.solicitud.folio }}</Link
                            >
                        </dd>
                    </div>
                    <div v-if="orden.cotizacion">
                        <dt class="text-xs text-muted-foreground">
                            Cotización
                        </dt>
                        <dd>
                            <Link
                                :href="cotizacionShow(orden.cotizacion.id)"
                                class="font-mono hover:underline"
                                >{{ orden.cotizacion.folio }}</Link
                            >
                        </dd>
                    </div>
                    <div v-if="orden.notas" class="sm:col-span-3 lg:col-span-6">
                        <dt class="text-xs text-muted-foreground">Notas</dt>
                        <dd class="whitespace-pre-line">{{ orden.notas }}</dd>
                    </div>
                </dl>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-lineas">
                <h2
                    id="seccion-lineas"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Líneas
                </h2>
                <DataTable
                    :columnas="columnasLineas"
                    :filas="lineas"
                    etiqueta="Líneas de la orden"
                    titulo-vacio="La orden no tiene líneas"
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
                    <template #celda-cantidad_recibida="{ fila }">
                        {{ formatearCantidad(fila.cantidad_recibida) }}
                    </template>
                    <template #celda-pendiente="{ fila }">
                        <span
                            :class="
                                Number(fila.pendiente) > 0
                                    ? 'font-medium'
                                    : 'text-muted-foreground'
                            "
                            >{{ formatearCantidad(fila.pendiente) }}</span
                        >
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
                    class="flex flex-col items-end gap-1 border-t px-4 py-3 text-compacto"
                    aria-label="Totales de la orden"
                >
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Subtotal</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(orden.subtotal_centavos) }}
                        </dd>
                    </div>
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Impuestos</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(orden.impuestos_centavos) }}
                        </dd>
                    </div>
                    <div class="flex gap-6 font-medium">
                        <dt>Total</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(orden.total_centavos) }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section
                :class="claseSeccion"
                aria-labelledby="seccion-recepciones"
            >
                <h2
                    id="seccion-recepciones"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Recepciones
                </h2>
                <DataTable
                    :columnas="columnasRecepciones"
                    :filas="recepciones"
                    etiqueta="Recepciones de la orden"
                    titulo-vacio="Sin recepciones"
                    descripcion-vacia="La mercancía recibida se registrará aquí y entrará al inventario."
                >
                    <template #celda-folio="{ fila }">
                        <Link
                            :href="recepcionShow(fila.id)"
                            class="font-mono hover:underline"
                            >{{ fila.folio }}</Link
                        >
                    </template>
                </DataTable>
            </section>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoEnviar"
            titulo="¿Marcar la orden como enviada?"
            descripcion="La orden quedará comprometida con el proveedor y ya no podrá editarse. Podrás registrar recepciones."
            texto-confirmar="Marcar como enviada"
            :procesando="enviando"
            @confirmar="enviar"
        />

        <DialogoConfirmacion
            v-model:open="dialogoCancelar"
            titulo="¿Cancelar la orden?"
            descripcion="La cancelación no se puede deshacer."
            texto-confirmar="Cancelar orden"
            texto-cancelar="Volver"
            tono="peligro"
            :procesando="formularioCancelar.processing"
            @confirmar="cancelarOrden"
        >
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Motivo"
                :error="formularioCancelar.errors.motivo"
                requerido
            >
                <Textarea
                    :id="id"
                    v-model="formularioCancelar.motivo"
                    rows="3"
                    maxlength="500"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    class="md:text-compacto"
                />
            </CampoFormulario>
            <p
                v-if="
                    (
                        formularioCancelar.errors as Record<
                            string,
                            string | undefined
                        >
                    ).estado
                "
                class="text-xs text-danger-foreground"
            >
                {{
                    (
                        formularioCancelar.errors as Record<
                            string,
                            string | undefined
                        >
                    ).estado
                }}
            </p>
        </DialogoConfirmacion>
    </div>
</template>
