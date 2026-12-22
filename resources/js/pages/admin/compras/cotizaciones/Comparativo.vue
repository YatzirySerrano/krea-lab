<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Scale } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { tonoEstadoCotizacion } from '@/components/compras/estadoCotizacion';
import { tonoEstadoSolicitud } from '@/components/compras/estadoSolicitud';
import {
    formatearCantidad,
    formatearCentavos,
    formatearCostoUnitario,
} from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import {
    seleccionar as rutaSeleccionar,
    show as cotizacionShow,
} from '@/routes/admin/compras/cotizaciones';
import {
    comparativo,
    index as solicitudesIndex,
    show as solicitudShow,
} from '@/routes/admin/compras/solicitudes';
import type { BreadcrumbItem } from '@/types';
import type {
    ArticuloComparativo,
    CotizacionComparativo,
    EstadoSolicitudCompra,
    PrecioComparativo,
} from '@/types/compras';

const props = defineProps<{
    solicitud: {
        id: number;
        folio: string;
        estado: EstadoSolicitudCompra;
        estado_etiqueta: string;
    };
    articulos: ArticuloComparativo[];
    cotizaciones: CotizacionComparativo[];
}>();

defineOptions({
    layout: (paginaProps: { solicitud: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Solicitudes de compra', href: solicitudesIndex() },
            {
                title: paginaProps.solicitud.folio,
                href: solicitudShow(paginaProps.solicitud.id),
            },
            {
                title: 'Comparativo',
                href: comparativo(paginaProps.solicitud.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

const totalArticulos = computed(() => props.articulos.length);

function precioDe(
    cotizacion: CotizacionComparativo,
    articulo: ArticuloComparativo,
): PrecioComparativo | null {
    return cotizacion.precios[String(articulo.articulo_id)] ?? null;
}

/* Selección como ganadora */
const porSeleccionar = ref<CotizacionComparativo | null>(null);
const dialogoSeleccionar = ref(false);
const seleccionando = ref(false);

function pedirSeleccion(cotizacion: CotizacionComparativo): void {
    porSeleccionar.value = cotizacion;
    dialogoSeleccionar.value = true;
}

function seleccionar(): void {
    if (porSeleccionar.value === null) {
        return;
    }

    router.visit(rutaSeleccionar(porSeleccionar.value.id), {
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

const page = usePage();
const errorAccion = computed(() => {
    const errores = page.props.errors as Record<string, string | undefined>;

    return errores.estado ?? errores.vigente_hasta;
});

const claseCabecera =
    'border-b px-3 py-2 text-left align-bottom text-xs font-medium text-muted-foreground';
const claseCelda = 'border-b px-3 py-2 align-top';
</script>

<template>
    <Head :title="`Comparativo ${solicitud.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="`Comparativo de cotizaciones · ${solicitud.folio}`"
            descripcion="Precio unitario sin impuestos por artículo. Se marca el mejor precio entre cotizaciones vigentes; los totales incluyen impuestos."
        >
            <template #default>
                <IndicadorEstado
                    :etiqueta="solicitud.estado_etiqueta"
                    :tono="tonoEstadoSolicitud(solicitud.estado)"
                />
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso v-if="errorAccion" tono="peligro">
                {{ errorAccion }}
            </Aviso>

            <EstadoVacio
                v-if="cotizaciones.length === 0"
                :icono="Scale"
                titulo="La solicitud aún no tiene cotizaciones"
                descripcion="Registra al menos dos cotizaciones de proveedores para compararlas."
            />

            <div
                v-else
                class="overflow-x-auto rounded-md border bg-surface"
                role="region"
                aria-label="Comparativo de cotizaciones"
                tabindex="0"
            >
                <table class="w-full min-w-max text-compacto">
                    <caption class="sr-only">
                        Precios por artículo de cada cotización de la solicitud
                        {{ solicitud.folio }}
                    </caption>
                    <thead>
                        <tr>
                            <th
                                scope="col"
                                :class="[
                                    claseCabecera,
                                    'sticky left-0 z-10 min-w-56 bg-surface',
                                ]"
                            >
                                Artículo
                            </th>
                            <th
                                v-for="cotizacion in cotizaciones"
                                :key="cotizacion.id"
                                scope="col"
                                :class="[claseCabecera, 'min-w-44 text-right']"
                            >
                                <Link
                                    :href="cotizacionShow(cotizacion.id)"
                                    class="font-mono text-compacto text-foreground hover:underline"
                                    >{{ cotizacion.folio }}</Link
                                >
                                <span
                                    class="block text-compacto font-medium text-foreground"
                                    >{{ cotizacion.proveedor }}</span
                                >
                                <span class="mt-1 flex justify-end">
                                    <IndicadorEstado
                                        :etiqueta="cotizacion.estado_etiqueta"
                                        :tono="
                                            tonoEstadoCotizacion(
                                                cotizacion.estado,
                                            )
                                        "
                                    />
                                </span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="articulo in articulos"
                            :key="articulo.articulo_id"
                        >
                            <th
                                scope="row"
                                :class="[
                                    claseCelda,
                                    'sticky left-0 z-10 bg-surface text-left font-normal',
                                ]"
                            >
                                {{ articulo.descripcion }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    <span v-if="articulo.sku" class="font-mono"
                                        >{{ articulo.sku }} ·
                                    </span>
                                    Solicitado:
                                    {{ formatearCantidad(articulo.cantidad) }}
                                    {{ articulo.unidad }}
                                </span>
                            </th>
                            <td
                                v-for="cotizacion in cotizaciones"
                                :key="cotizacion.id"
                                :class="[claseCelda, 'text-right']"
                                data-numerico
                            >
                                <template
                                    v-for="precio in [
                                        precioDe(cotizacion, articulo),
                                    ]"
                                    :key="`${cotizacion.id}-${articulo.articulo_id}`"
                                >
                                    <template v-if="precio">
                                        <span
                                            :class="
                                                precio.es_mejor
                                                    ? 'font-semibold text-success-foreground'
                                                    : ''
                                            "
                                            >{{
                                                formatearCostoUnitario(
                                                    precio.costo_unitario,
                                                )
                                            }}</span
                                        >
                                        <span
                                            v-if="precio.es_mejor"
                                            class="block text-xs text-success-foreground"
                                            >Mejor precio</span
                                        >
                                        <span
                                            class="block text-xs text-muted-foreground"
                                            >{{
                                                formatearCantidad(
                                                    precio.cantidad,
                                                )
                                            }}
                                            {{ articulo.unidad }} ·
                                            {{
                                                formatearCentavos(
                                                    precio.subtotal_centavos,
                                                )
                                            }}</span
                                        >
                                    </template>
                                    <span v-else class="text-muted-foreground"
                                        >No cotizado</span
                                    >
                                </template>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th
                                scope="row"
                                :class="[
                                    claseCelda,
                                    'sticky left-0 z-10 bg-surface text-left font-medium',
                                ]"
                            >
                                Total con impuestos
                            </th>
                            <td
                                v-for="cotizacion in cotizaciones"
                                :key="cotizacion.id"
                                :class="[claseCelda, 'text-right font-medium']"
                                data-numerico
                            >
                                {{
                                    formatearCentavos(cotizacion.total_centavos)
                                }}
                            </td>
                        </tr>
                        <tr>
                            <th
                                scope="row"
                                :class="[
                                    claseCelda,
                                    'sticky left-0 z-10 bg-surface text-left font-normal text-muted-foreground',
                                ]"
                            >
                                Artículos cubiertos
                            </th>
                            <td
                                v-for="cotizacion in cotizaciones"
                                :key="cotizacion.id"
                                :class="[
                                    claseCelda,
                                    'text-right',
                                    cotizacion.articulos_cubiertos <
                                    totalArticulos
                                        ? 'text-warning-foreground'
                                        : '',
                                ]"
                                data-numerico
                            >
                                {{ cotizacion.articulos_cubiertos }} de
                                {{ totalArticulos }}
                            </td>
                        </tr>
                        <tr>
                            <th
                                scope="row"
                                :class="[
                                    claseCelda,
                                    'sticky left-0 z-10 bg-surface text-left font-normal text-muted-foreground',
                                ]"
                            >
                                Vigencia
                            </th>
                            <td
                                v-for="cotizacion in cotizaciones"
                                :key="cotizacion.id"
                                :class="[
                                    claseCelda,
                                    'text-right',
                                    cotizacion.vigente
                                        ? ''
                                        : 'text-danger-foreground',
                                ]"
                            >
                                {{
                                    cotizacion.vigente_hasta ??
                                    'Sin fecha límite'
                                }}
                                <span
                                    v-if="!cotizacion.vigente"
                                    class="block text-xs"
                                    >Vencida</span
                                >
                            </td>
                        </tr>
                        <tr>
                            <th
                                scope="row"
                                :class="[
                                    claseCelda,
                                    'sticky left-0 z-10 bg-surface text-left font-normal text-muted-foreground',
                                ]"
                            >
                                Días de entrega
                            </th>
                            <td
                                v-for="cotizacion in cotizaciones"
                                :key="cotizacion.id"
                                :class="[claseCelda, 'text-right']"
                                data-numerico
                            >
                                {{ cotizacion.dias_entrega ?? '—' }}
                            </td>
                        </tr>
                        <tr>
                            <th
                                scope="row"
                                class="sticky left-0 z-10 bg-surface px-3 py-2"
                            >
                                <span class="sr-only">Acciones</span>
                            </th>
                            <td
                                v-for="cotizacion in cotizaciones"
                                :key="cotizacion.id"
                                class="px-3 py-2 text-right"
                            >
                                <Button
                                    v-if="cotizacion.puede_seleccionar"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="h-7"
                                    @click="pedirSeleccion(cotizacion)"
                                >
                                    Seleccionar
                                </Button>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoSeleccionar"
            :titulo="`¿Seleccionar ${porSeleccionar?.folio ?? ''} como ganadora?`"
            :descripcion="`Las demás cotizaciones de la solicitud ${solicitud.folio} quedarán descartadas. Después podrás generar la orden de compra con los precios de ${porSeleccionar?.proveedor ?? 'este proveedor'}.`"
            texto-confirmar="Seleccionar"
            :procesando="seleccionando"
            @confirmar="seleccionar"
        />
    </div>
</template>
