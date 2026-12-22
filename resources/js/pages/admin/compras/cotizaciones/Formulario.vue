<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { articuloParaSelector } from '@/components/compras/articulos';
import {
    centavosAPesos,
    estimarImporteCentavos,
    formatearCentavos,
} from '@/components/inventario/formato';
import SelectorArticulo from '@/components/inventario/SelectorArticulo.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    create,
    edit,
    index,
    show,
    store,
    update,
} from '@/routes/admin/compras/cotizaciones';
import { show as solicitudShow } from '@/routes/admin/compras/solicitudes';
import type { BreadcrumbItem, OpcionSelector } from '@/types';
import type {
    CotizacionProveedorEdicion,
    OpcionImpuesto,
    SolicitudParaCotizar,
} from '@/types/compras';
import type { ArticuloResumen } from '@/types/inventario';

type LineaFormulario = {
    clave: number;
    articulo: ArticuloResumen | null;
    linea_solicitud_compra_id: number | null;
    cantidad: string;
    costo_unitario: string;
    impuesto_id: string;
};

const props = defineProps<{
    cotizacion: CotizacionProveedorEdicion | null;
    solicitud: SolicitudParaCotizar | null;
    proveedores: OpcionSelector[];
    impuestos: OpcionImpuesto[];
    fechaHoy: string;
}>();

defineOptions({
    layout: (paginaProps: {
        cotizacion: { id: number; folio: string } | null;
    }) => ({
        breadcrumbs: (paginaProps.cotizacion
            ? [
                  { title: 'Cotizaciones de proveedor', href: index() },
                  {
                      title: paginaProps.cotizacion.folio,
                      href: show(paginaProps.cotizacion.id),
                  },
                  { title: 'Editar', href: edit(paginaProps.cotizacion.id) },
              ]
            : [
                  { title: 'Cotizaciones de proveedor', href: index() },
                  { title: 'Registrar cotización', href: create() },
              ]) satisfies BreadcrumbItem[],
    }),
});

/** Tamaño máximo del archivo adjunto (coincide con la validación del servidor). */
const TAMANO_MAXIMO_BYTES = 10 * 1024 * 1024;

let siguienteClave = 0;

function nuevaClave(): number {
    siguienteClave += 1;

    return siguienteClave;
}

function lineaVacia(): LineaFormulario {
    return {
        clave: nuevaClave(),
        articulo: null,
        linea_solicitud_compra_id: null,
        cantidad: '',
        costo_unitario: '',
        impuesto_id: '',
    };
}

function lineasIniciales(): LineaFormulario[] {
    if (props.cotizacion) {
        return props.cotizacion.lineas.map((linea) => ({
            clave: nuevaClave(),
            articulo: articuloParaSelector(linea.articulo),
            linea_solicitud_compra_id: linea.linea_solicitud_compra_id,
            cantidad: linea.cantidad,
            costo_unitario: centavosAPesos(linea.costo_unitario),
            impuesto_id:
                linea.impuesto_id === null ? '' : String(linea.impuesto_id),
        }));
    }

    if (props.solicitud && props.solicitud.lineas.length > 0) {
        return props.solicitud.lineas.map((linea) => ({
            clave: nuevaClave(),
            articulo: articuloParaSelector(linea.articulo),
            linea_solicitud_compra_id: linea.id,
            cantidad: linea.cantidad,
            costo_unitario: '',
            impuesto_id: '',
        }));
    }

    return [lineaVacia()];
}

const formulario = useForm({
    proveedor_id: props.cotizacion?.proveedor_id ?? '',
    referencia_proveedor: props.cotizacion?.referencia_proveedor ?? '',
    fecha_cotizacion: props.cotizacion?.fecha_cotizacion ?? props.fechaHoy,
    vigente_hasta: props.cotizacion?.vigente_hasta ?? '',
    dias_entrega:
        props.cotizacion?.dias_entrega === null ||
        props.cotizacion?.dias_entrega === undefined
            ? ''
            : String(props.cotizacion.dias_entrega),
    condiciones: props.cotizacion?.condiciones ?? '',
    archivo: null as File | null,
    quitar_archivo: false,
    lineas: lineasIniciales(),
});

const entradaArchivo = ref<HTMLInputElement | null>(null);
const errorArchivoLocal = ref<string | null>(null);

function alSeleccionarArchivo(evento: Event): void {
    const archivo = (evento.target as HTMLInputElement).files?.[0] ?? null;
    errorArchivoLocal.value = null;

    if (archivo && archivo.size > TAMANO_MAXIMO_BYTES) {
        errorArchivoLocal.value = 'El archivo no puede superar 10 MB.';
        formulario.archivo = null;

        if (entradaArchivo.value) {
            entradaArchivo.value.value = '';
        }

        return;
    }

    formulario.archivo = archivo;
}

const opcionesImpuesto = computed<OpcionSelector[]>(() =>
    props.impuestos.map(({ valor, etiqueta }) => ({ valor, etiqueta })),
);

const articulosElegidos = computed(() =>
    formulario.lineas
        .map((linea) => linea.articulo?.id)
        .filter((id): id is number => id !== undefined),
);

function errorDe(clave: string): string | undefined {
    return (formulario.errors as Record<string, string | undefined>)[clave];
}

function agregarLinea(): void {
    formulario.lineas.push(lineaVacia());
}

function quitarLinea(indice: number): void {
    formulario.lineas.splice(indice, 1);
}

function tasaDe(impuestoId: string): number {
    const impuesto = props.impuestos.find((i) => i.valor === impuestoId);

    return impuesto ? Number(impuesto.tasa) : 0;
}

const estimacion = computed(() => {
    let subtotal = 0;
    let impuestos = 0;

    for (const linea of formulario.lineas) {
        const importe = estimarImporteCentavos(
            linea.cantidad,
            linea.costo_unitario,
        );
        subtotal += importe;
        impuestos += Math.round(importe * tasaDe(linea.impuesto_id));
    }

    return { subtotal, impuestos, total: subtotal + impuestos };
});

function guardar(): void {
    const cotizacion = props.cotizacion;

    formulario
        .transform((datos) => ({
            ...datos,
            ...(cotizacion ? { _method: 'put' } : {}),
            solicitud_compra_id: props.solicitud?.id ?? '',
            lineas: datos.lineas.map((linea) => ({
                articulo_inventario_id: linea.articulo?.id ?? '',
                linea_solicitud_compra_id:
                    linea.linea_solicitud_compra_id ?? '',
                cantidad: linea.cantidad,
                costo_unitario: linea.costo_unitario,
                impuesto_id: linea.impuesto_id,
            })),
        }))
        .post(cotizacion ? update.url(cotizacion.id) : store.url(), {
            preserveScroll: true,
            forceFormData: true,
        });
}

const claseInput = 'h-8 md:text-compacto';
</script>

<template>
    <Head
        :title="
            cotizacion ? `Editar ${cotizacion.folio}` : 'Registrar cotización'
        "
    />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="
                cotizacion
                    ? `Editar ${cotizacion.folio}`
                    : 'Registrar cotización de proveedor'
            "
            descripcion="Captura los precios tal como los ofertó el proveedor. Los importes definitivos los calcula el sistema al guardar."
        />

        <form
            class="flex max-w-6xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <Aviso v-if="proveedores.length === 0" tono="advertencia">
                No hay proveedores activos. Registra un proveedor antes de
                capturar cotizaciones.
            </Aviso>
            <Aviso v-if="solicitud" tono="info">
                Cotización para la solicitud
                <Link
                    :href="solicitudShow(solicitud.id)"
                    class="font-mono font-medium underline"
                    >{{ solicitud.folio }}</Link
                >.
                <template v-if="!cotizacion">
                    Los artículos se precargan desde la solicitud; quita los que
                    el proveedor no cotizó.
                </template>
            </Aviso>
            <Aviso v-if="errorDe('solicitud_compra_id')" tono="peligro">
                {{ errorDe('solicitud_compra_id') }}
            </Aviso>

            <section
                class="rounded-md border bg-surface"
                aria-labelledby="seccion-encabezado"
            >
                <h2
                    id="seccion-encabezado"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Encabezado
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4">
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Proveedor"
                        :error="formulario.errors.proveedor_id"
                        requerido
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="formulario.proveedor_id"
                            :opciones="proveedores"
                            etiqueta="Proveedor"
                            texto-todos="Selecciona…"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Referencia del proveedor"
                        :error="formulario.errors.referencia_proveedor"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.referencia_proveedor"
                            maxlength="60"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Fecha de la cotización"
                        :error="formulario.errors.fecha_cotizacion"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha_cotizacion"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Vigente hasta"
                        :error="formulario.errors.vigente_hasta"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.vigente_hasta"
                            type="date"
                            :min="formulario.fecha_cotizacion"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Días de entrega"
                        :error="formulario.errors.dias_entrega"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.dias_entrega"
                            type="number"
                            min="0"
                            max="365"
                            step="1"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Archivo de la cotización"
                        :error="errorArchivoLocal ?? formulario.errors.archivo"
                        opcional
                        class="sm:col-span-2 lg:col-span-3"
                    >
                        <input
                            :id="id"
                            ref="entradaArchivo"
                            type="file"
                            accept="application/pdf,image/jpeg,image/png,image/webp"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="block w-full text-compacto file:mr-3 file:rounded-md file:border file:border-input file:bg-transparent file:px-2.5 file:py-1 file:text-compacto file:text-foreground"
                            @change="alSeleccionarArchivo"
                        />
                        <p class="text-xs text-muted-foreground">
                            PDF o imagen (JPG, PNG o WebP), hasta 10 MB. Se
                            guarda en almacenamiento privado.
                            <template v-if="cotizacion?.archivo_nombre">
                                Archivo actual:
                                <span class="font-medium">{{
                                    cotizacion.archivo_nombre
                                }}</span
                                >. Si eliges otro, lo reemplaza.
                            </template>
                        </p>
                    </CampoFormulario>
                    <label
                        v-if="cotizacion?.archivo_nombre"
                        class="flex items-center gap-2 self-end text-compacto"
                    >
                        <Checkbox
                            v-model="formulario.quitar_archivo"
                            :disabled="formulario.archivo !== null"
                        />
                        Quitar el archivo actual
                    </label>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Condiciones"
                        :error="formulario.errors.condiciones"
                        opcional
                        class="sm:col-span-2 lg:col-span-4"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.condiciones"
                            rows="2"
                            maxlength="2000"
                            placeholder="Condiciones de pago, flete, mínimos de compra…"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                </div>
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
                            Precios ofertados
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Precio unitario en pesos por unidad del artículo,
                            sin impuestos.
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-7"
                        @click="agregarLinea"
                    >
                        <Plus />
                        Agregar artículo
                    </Button>
                </div>

                <InputError
                    :message="formulario.errors.lineas"
                    class="px-4 pt-3"
                />

                <ol class="divide-y">
                    <li
                        v-for="(linea, indice) in formulario.lineas"
                        :key="linea.clave"
                        class="grid gap-3 px-4 py-3 md:grid-cols-[minmax(0,2.4fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_auto]"
                    >
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            :etiqueta="`Artículo ${indice + 1}`"
                            :error="
                                errorDe(
                                    `lineas.${indice}.articulo_inventario_id`,
                                ) ??
                                errorDe(
                                    `lineas.${indice}.linea_solicitud_compra_id`,
                                )
                            "
                            requerido
                        >
                            <SelectorArticulo
                                :id="id"
                                v-model="linea.articulo"
                                :proveedor-id="formulario.proveedor_id"
                                :excluir="
                                    articulosElegidos.filter(
                                        (elegido) =>
                                            elegido !== linea.articulo?.id,
                                    )
                                "
                                :deshabilitado="
                                    linea.linea_solicitud_compra_id !== null
                                "
                                :invalido="invalido"
                                :described-by="describedBy"
                            />
                            <p
                                v-if="linea.linea_solicitud_compra_id !== null"
                                class="text-xs text-muted-foreground"
                            >
                                Artículo de la solicitud.
                            </p>
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            :etiqueta="`Cantidad${linea.articulo ? ` (${linea.articulo.unidad})` : ''}`"
                            :error="errorDe(`lineas.${indice}.cantidad`)"
                            requerido
                        >
                            <Input
                                :id="id"
                                v-model="linea.cantidad"
                                inputmode="decimal"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Precio unitario"
                            :error="errorDe(`lineas.${indice}.costo_unitario`)"
                            requerido
                        >
                            <Input
                                :id="id"
                                v-model="linea.costo_unitario"
                                inputmode="decimal"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id }"
                            etiqueta="Impuesto"
                            :error="errorDe(`lineas.${indice}.impuesto_id`)"
                        >
                            <SelectorFiltro
                                :id="id"
                                v-model="linea.impuesto_id"
                                :opciones="opcionesImpuesto"
                                :etiqueta="`Impuesto de la línea ${indice + 1}`"
                                texto-todos="Sin impuesto"
                            />
                        </CampoFormulario>
                        <div
                            class="flex items-end justify-between gap-2 md:flex-col md:items-end"
                        >
                            <span
                                class="text-compacto text-muted-foreground"
                                data-numerico
                                title="Importe estimado sin impuestos"
                                >{{
                                    formatearCentavos(
                                        estimarImporteCentavos(
                                            linea.cantidad,
                                            linea.costo_unitario,
                                        ),
                                    )
                                }}</span
                            >
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7"
                                :disabled="formulario.lineas.length === 1"
                                :aria-label="`Quitar línea ${indice + 1}`"
                                @click="quitarLinea(indice)"
                            >
                                <Trash2 />
                            </Button>
                        </div>
                    </li>
                </ol>

                <dl
                    class="flex flex-col items-end gap-1 border-t px-4 py-3 text-compacto"
                    aria-label="Totales estimados"
                >
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Subtotal estimado</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(estimacion.subtotal) }}
                        </dd>
                    </div>
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">
                            Impuestos estimados
                        </dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(estimacion.impuestos) }}
                        </dd>
                    </div>
                    <div class="flex gap-6 font-medium">
                        <dt>Total estimado</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(estimacion.total) }}
                        </dd>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Estimación en pantalla. Los importes oficiales se
                        calculan en el servidor al guardar.
                    </p>
                </dl>
            </section>

            <div class="flex items-center gap-3">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="
                        formulario.processing || proveedores.length === 0
                    "
                >
                    <Spinner v-if="formulario.processing" />
                    {{
                        cotizacion ? 'Guardar cambios' : 'Registrar cotización'
                    }}
                </Button>
                <Button as-child variant="outline" size="sm">
                    <Link
                        :href="
                            cotizacion
                                ? show(cotizacion.id)
                                : solicitud
                                  ? solicitudShow(solicitud.id)
                                  : index()
                        "
                        >Cancelar</Link
                    >
                </Button>
                <progress
                    v-if="formulario.progress"
                    :value="formulario.progress.percentage"
                    max="100"
                    class="h-1.5 w-32"
                    aria-label="Progreso de carga del archivo"
                />
            </div>
        </form>
    </div>
</template>
