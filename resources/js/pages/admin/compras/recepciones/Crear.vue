<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import {
    centavosAPesos,
    estimarImporteCentavos,
    formatearCantidad,
    formatearCentavos,
    formatearCostoUnitario,
    nuevaClaveIdempotencia,
    sinCerosSobrantes,
} from '@/components/inventario/formato';
import { ubicacionesDe } from '@/components/inventario/ubicacionesYLotes';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { index, show } from '@/routes/admin/compras/ordenes';
import { create, store } from '@/routes/admin/compras/recepciones';
import type { BreadcrumbItem, OpcionSelector } from '@/types';
import type { LineaRecepcionPendiente } from '@/types/compras';
import type {
    OpcionSelectorAlmacen,
    UbicacionesPorAlmacen,
} from '@/types/inventario';

/** El servidor indica por línea si el artículo controla lotes. */
type LineaPorRecibir = LineaRecepcionPendiente & { controla_lotes?: boolean };

const props = defineProps<{
    orden: {
        id: number;
        folio: string;
        proveedor: string;
        almacen_id: number;
        estado_etiqueta: string;
    };
    lineas: LineaPorRecibir[];
    almacenes: OpcionSelectorAlmacen[];
    ubicaciones: UbicacionesPorAlmacen;
    fechaHoy: string;
    /** Sin permiso de precios no se muestran ni capturan costos: se usa el de la orden. */
    verPrecios: boolean;
}>();

defineOptions({
    layout: (paginaProps: { orden: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Órdenes de compra', href: index() },
            {
                title: paginaProps.orden.folio,
                href: show(paginaProps.orden.id),
            },
            {
                title: 'Registrar recepción',
                href: create(paginaProps.orden.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

const opcionesAlmacen = computed<OpcionSelector[]>(() =>
    props.almacenes.map(({ valor, etiqueta }) => ({ valor, etiqueta })),
);

const almacenInicial = props.almacenes.some(
    (almacen) => almacen.valor === String(props.orden.almacen_id),
)
    ? String(props.orden.almacen_id)
    : (props.almacenes.find((almacen) => almacen.es_predeterminado)?.valor ??
      '');

const formulario = useForm({
    clave_idempotencia: nuevaClaveIdempotencia(),
    almacen_id: almacenInicial,
    fecha: props.fechaHoy,
    notas: '',
    lineas: props.lineas.map((linea) => ({
        linea_orden_compra_id: linea.id,
        cantidad:
            Number(linea.pendiente) > 0
                ? sinCerosSobrantes(linea.pendiente)
                : '0',
        costo_unitario:
            linea.costo_unitario === null
                ? ''
                : centavosAPesos(linea.costo_unitario),
        ubicacion_almacen_id: '',
        lote_codigo: '',
        lote_fecha_caducidad: '',
    })),
});

const opcionesUbicacion = computed<OpcionSelector[]>(() =>
    ubicacionesDe(props.ubicaciones, formulario.almacen_id),
);
const hayLotes = computed(() =>
    props.lineas.some((linea) => linea.controla_lotes === true),
);
const mostrarUbicacionLote = computed(
    () => opcionesUbicacion.value.length > 0 || hayLotes.value,
);

watch(
    () => formulario.almacen_id,
    () => {
        formulario.lineas.forEach((linea) => {
            linea.ubicacion_almacen_id = '';
        });
    },
);

function errorDe(clave: string): string | undefined {
    return (formulario.errors as Record<string, string | undefined>)[clave];
}

const importeEstimado = computed(() =>
    formulario.lineas.reduce(
        (total, linea) =>
            total +
            estimarImporteCentavos(linea.cantidad, linea.costo_unitario),
        0,
    ),
);

function recibirTodo(): void {
    formulario.lineas.forEach((linea, indice) => {
        const pendiente = props.lineas[indice]?.pendiente ?? '0';
        linea.cantidad =
            Number(pendiente) > 0 ? sinCerosSobrantes(pendiente) : '0';
    });
}

function guardar(): void {
    formulario
        .transform((datos) => ({
            ...datos,
            lineas: datos.lineas.map(({ costo_unitario, ...linea }, indice) => {
                const controlaLotes =
                    props.lineas[indice]?.controla_lotes === true;

                return {
                    ...linea,
                    ...(props.verPrecios ? { costo_unitario } : {}),
                    lote_codigo: controlaLotes ? linea.lote_codigo : '',
                    lote_fecha_caducidad: controlaLotes
                        ? linea.lote_fecha_caducidad
                        : '',
                };
            }),
        }))
        .submit(store(props.orden.id), { preserveScroll: true });
}

const claseInput = 'h-8 text-right tabular-nums md:text-compacto';
</script>

<template>
    <Head :title="`Recepción de ${orden.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="`Registrar recepción de ${orden.folio}`"
            :descripcion="`${orden.proveedor} · ${orden.estado_etiqueta}. Lo recibido entra al inventario al costo real capturado.`"
        />

        <form
            class="flex max-w-6xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <section
                class="grid gap-4 rounded-md border bg-surface p-4 sm:grid-cols-3"
                aria-label="Datos de la recepción"
            >
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Almacén que recibe"
                    :error="formulario.errors.almacen_id"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.almacen_id"
                        :opciones="opcionesAlmacen"
                        etiqueta="Almacén que recibe"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Fecha de recepción"
                    :error="formulario.errors.fecha"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.fecha"
                        type="date"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="h-8 md:text-compacto"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Notas"
                    :error="formulario.errors.notas"
                    opcional
                >
                    <Textarea
                        :id="id"
                        v-model="formulario.notas"
                        rows="1"
                        maxlength="2000"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="min-h-8 md:text-compacto"
                    />
                </CampoFormulario>
            </section>

            <section
                class="rounded-md border bg-surface"
                aria-labelledby="seccion-lineas"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
                >
                    <div>
                        <h2
                            id="seccion-lineas"
                            class="text-compacto font-medium"
                        >
                            Cantidades recibidas
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Deja en 0 lo que no llegó.
                            <template v-if="verPrecios"
                                >El costo real (pesos por unidad, sin impuestos)
                                puede diferir del de la orden.</template
                            >
                            <template v-else
                                >Lo recibido se registra al costo pactado en la
                                orden.</template
                            >
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-7"
                        @click="recibirTodo"
                    >
                        Recibir todo lo pendiente
                    </Button>
                </div>

                <InputError
                    :message="
                        formulario.errors.lineas ??
                        errorDe('estado') ??
                        errorDe('lote')
                    "
                    class="px-4 pt-3"
                />

                <div class="overflow-x-auto">
                    <table class="w-full text-compacto">
                        <caption class="sr-only">
                            Líneas por recibir
                        </caption>
                        <thead
                            class="bg-surface-sunken text-xs text-muted-foreground"
                        >
                            <tr>
                                <th class="px-4 py-2 text-left font-medium">
                                    Artículo
                                </th>
                                <th class="px-3 py-2 text-right font-medium">
                                    Pedido
                                </th>
                                <th class="px-3 py-2 text-right font-medium">
                                    Recibido
                                </th>
                                <th class="px-3 py-2 text-right font-medium">
                                    Pendiente
                                </th>
                                <th
                                    v-if="verPrecios"
                                    class="px-3 py-2 text-right font-medium"
                                >
                                    Costo en orden
                                </th>
                                <th
                                    class="w-36 px-3 py-2 text-right font-medium"
                                >
                                    Recibir ahora
                                </th>
                                <th
                                    v-if="verPrecios"
                                    class="w-36 px-3 py-2 text-right font-medium"
                                >
                                    Costo real
                                </th>
                                <th
                                    v-if="mostrarUbicacionLote"
                                    class="w-56 px-3 py-2 text-left font-medium"
                                >
                                    Ubicación / lote
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="(linea, indice) in lineas"
                                :key="linea.id"
                                class="align-top"
                            >
                                <td class="px-4 py-2">
                                    {{ linea.descripcion }}
                                    <span
                                        v-if="linea.sku"
                                        class="block font-mono text-xs text-muted-foreground"
                                        >{{ linea.sku }}</span
                                    >
                                </td>
                                <td class="px-3 py-2 text-right">
                                    {{ formatearCantidad(linea.cantidad) }}
                                    <span
                                        class="text-xs text-muted-foreground"
                                        >{{ linea.unidad }}</span
                                    >
                                </td>
                                <td class="px-3 py-2 text-right">
                                    {{
                                        formatearCantidad(
                                            linea.cantidad_recibida,
                                        )
                                    }}
                                </td>
                                <td class="px-3 py-2 text-right font-medium">
                                    {{ formatearCantidad(linea.pendiente) }}
                                </td>
                                <td
                                    v-if="verPrecios"
                                    class="px-3 py-2 text-right"
                                >
                                    {{
                                        formatearCostoUnitario(
                                            linea.costo_unitario,
                                        )
                                    }}
                                </td>
                                <td class="px-3 py-2">
                                    <Input
                                        v-model="
                                            formulario.lineas[indice].cantidad
                                        "
                                        inputmode="decimal"
                                        :disabled="Number(linea.pendiente) <= 0"
                                        :aria-label="`Cantidad recibida de ${linea.descripcion}`"
                                        :aria-invalid="
                                            errorDe(`lineas.${indice}.cantidad`)
                                                ? true
                                                : undefined
                                        "
                                        :class="claseInput"
                                    />
                                    <InputError
                                        :message="
                                            errorDe(`lineas.${indice}.cantidad`)
                                        "
                                        class="mt-1"
                                    />
                                </td>
                                <td v-if="verPrecios" class="px-3 py-2">
                                    <Input
                                        v-model="
                                            formulario.lineas[indice]
                                                .costo_unitario
                                        "
                                        inputmode="decimal"
                                        :aria-label="`Costo real por unidad de ${linea.descripcion}`"
                                        :aria-invalid="
                                            errorDe(
                                                `lineas.${indice}.costo_unitario`,
                                            )
                                                ? true
                                                : undefined
                                        "
                                        :class="claseInput"
                                    />
                                    <InputError
                                        :message="
                                            errorDe(
                                                `lineas.${indice}.costo_unitario`,
                                            )
                                        "
                                        class="mt-1"
                                    />
                                </td>
                                <td
                                    v-if="mostrarUbicacionLote"
                                    class="px-3 py-2"
                                >
                                    <div class="flex flex-col gap-1.5">
                                        <SelectorFiltro
                                            v-if="opcionesUbicacion.length > 0"
                                            v-model="
                                                formulario.lineas[indice]
                                                    .ubicacion_almacen_id
                                            "
                                            :opciones="opcionesUbicacion"
                                            :etiqueta="`Ubicación para ${linea.descripcion}`"
                                            texto-todos="Sin ubicación"
                                        />
                                        <InputError
                                            :message="
                                                errorDe(
                                                    `lineas.${indice}.ubicacion_almacen_id`,
                                                )
                                            "
                                        />
                                        <template v-if="linea.controla_lotes">
                                            <Input
                                                v-model="
                                                    formulario.lineas[indice]
                                                        .lote_codigo
                                                "
                                                autocomplete="off"
                                                maxlength="60"
                                                placeholder="Lote (obligatorio)"
                                                :aria-label="`Lote de ${linea.descripcion}`"
                                                :aria-invalid="
                                                    errorDe(
                                                        `lineas.${indice}.lote_codigo`,
                                                    )
                                                        ? true
                                                        : undefined
                                                "
                                                class="h-8 font-mono uppercase md:text-compacto"
                                            />
                                            <InputError
                                                :message="
                                                    errorDe(
                                                        `lineas.${indice}.lote_codigo`,
                                                    )
                                                "
                                            />
                                            <label
                                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                                            >
                                                Caducidad
                                                <Input
                                                    v-model="
                                                        formulario.lineas[
                                                            indice
                                                        ].lote_fecha_caducidad
                                                    "
                                                    type="date"
                                                    :aria-label="`Caducidad del lote de ${linea.descripcion}`"
                                                    class="h-7 md:text-compacto"
                                                />
                                            </label>
                                            <InputError
                                                :message="
                                                    errorDe(
                                                        `lineas.${indice}.lote_fecha_caducidad`,
                                                    )
                                                "
                                            />
                                        </template>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p
                    v-if="verPrecios"
                    class="border-t px-4 py-3 text-right text-compacto text-muted-foreground"
                >
                    Importe estimado de lo recibido:
                    <span class="font-medium text-foreground" data-numerico>{{
                        formatearCentavos(importeEstimado)
                    }}</span>
                </p>
            </section>

            <InputError :message="formulario.errors.clave_idempotencia" />

            <div class="flex gap-2">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    Registrar recepción
                </Button>
                <Button as-child variant="outline" size="sm">
                    <Link :href="show(orden.id)">Cancelar</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
