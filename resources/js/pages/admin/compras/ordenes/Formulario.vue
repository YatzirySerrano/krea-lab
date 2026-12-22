<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import {
    centavosAPesos,
    estimarImporteCentavos,
    formatearCentavos,
} from '@/components/inventario/formato';
import SelectorArticulo from '@/components/inventario/SelectorArticulo.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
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
} from '@/routes/admin/compras/ordenes';
import type { BreadcrumbItem, OpcionSelector } from '@/types';
import type { OpcionImpuesto, OrdenCompraResumen } from '@/types/compras';
import type {
    ArticuloResumen,
    OpcionSelectorAlmacen,
} from '@/types/inventario';

type LineaEdicion = {
    articulo: {
        id: number;
        nombre: string;
        sku: string | null;
        unidad: string;
    };
    descripcion: string;
    cantidad: string;
    costo_unitario: string;
    impuesto_id: number | null;
};

type OrdenEdicion = OrdenCompraResumen & {
    fecha_emision_valor: string;
    fecha_esperada_valor: string | null;
    lineas: LineaEdicion[];
};

type LineaFormulario = {
    clave: number;
    articulo: ArticuloResumen | null;
    descripcion: string;
    cantidad: string;
    costo_unitario: string;
    impuesto_id: string;
};

const props = defineProps<{
    orden: OrdenEdicion | null;
    proveedorInicial: string;
    proveedores: OpcionSelector[];
    almacenes: OpcionSelectorAlmacen[];
    impuestos: OpcionImpuesto[];
    fechaHoy: string;
}>();

defineOptions({
    layout: (paginaProps: { orden: { id: number; folio: string } | null }) => ({
        breadcrumbs: (paginaProps.orden
            ? [
                  { title: 'Órdenes de compra', href: index() },
                  {
                      title: paginaProps.orden.folio,
                      href: show(paginaProps.orden.id),
                  },
                  { title: 'Editar', href: edit(paginaProps.orden.id) },
              ]
            : [
                  { title: 'Órdenes de compra', href: index() },
                  { title: 'Nueva orden', href: create() },
              ]) satisfies BreadcrumbItem[],
    }),
});

let siguienteClave = 0;

function lineaVacia(): LineaFormulario {
    siguienteClave += 1;

    return {
        clave: siguienteClave,
        articulo: null,
        descripcion: '',
        cantidad: '',
        costo_unitario: '',
        impuesto_id: '',
    };
}

const lineasIniciales: LineaFormulario[] = props.orden
    ? props.orden.lineas.map((linea) => {
          siguienteClave += 1;

          return {
              clave: siguienteClave,
              articulo: {
                  ...linea.articulo,
                  tipo: '',
                  existencia: '0',
                  costo_promedio: null,
                  costo_referencia: null,
                  controla_lotes: false,
              },
              descripcion: linea.descripcion,
              cantidad: linea.cantidad,
              costo_unitario: centavosAPesos(linea.costo_unitario),
              impuesto_id:
                  linea.impuesto_id === null ? '' : String(linea.impuesto_id),
          };
      })
    : [lineaVacia()];

const formulario = useForm({
    proveedor_id: props.orden
        ? String(props.orden.proveedor_id)
        : props.proveedorInicial,
    almacen_id: props.orden
        ? String(props.orden.almacen_id)
        : (props.almacenes.find((almacen) => almacen.es_predeterminado)
              ?.valor ?? ''),
    fecha_emision: props.orden?.fecha_emision_valor ?? props.fechaHoy,
    fecha_esperada: props.orden?.fecha_esperada_valor ?? '',
    notas: props.orden?.notas ?? '',
    lineas: lineasIniciales,
});

const opcionesAlmacen = computed<OpcionSelector[]>(() =>
    props.almacenes.map(({ valor, etiqueta }) => ({ valor, etiqueta })),
);
const opcionesImpuesto = computed<OpcionSelector[]>(() =>
    props.impuestos.map(({ valor, etiqueta }) => ({ valor, etiqueta })),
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

function alElegirArticulo(
    linea: LineaFormulario,
    articulo: ArticuloResumen | null,
): void {
    linea.articulo = articulo;

    if (articulo?.costo_referencia && linea.costo_unitario === '') {
        linea.costo_unitario = centavosAPesos(articulo.costo_referencia);
    }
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
    formulario
        .transform((datos) => ({
            ...datos,
            lineas: datos.lineas.map((linea) => ({
                articulo_inventario_id: linea.articulo?.id ?? null,
                descripcion: linea.descripcion,
                cantidad: linea.cantidad,
                costo_unitario: linea.costo_unitario,
                impuesto_id:
                    linea.impuesto_id === '' ? null : linea.impuesto_id,
            })),
        }))
        .submit(props.orden ? update(props.orden.id) : store(), {
            preserveScroll: true,
        });
}

const claseInput = 'h-8 md:text-compacto';
</script>

<template>
    <Head :title="orden ? `Editar ${orden.folio}` : 'Nueva orden de compra'" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="orden ? `Editar ${orden.folio}` : 'Nueva orden de compra'"
            descripcion="Se guarda como borrador. Los importes definitivos los calcula el sistema al guardar."
        />

        <form
            class="flex max-w-6xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <Aviso v-if="proveedores.length === 0" tono="advertencia">
                No hay proveedores activos. Registra un proveedor antes de crear
                órdenes de compra.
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
                        v-slot="{ id }"
                        etiqueta="Almacén de entrega"
                        :error="formulario.errors.almacen_id"
                        requerido
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="formulario.almacen_id"
                            :opciones="opcionesAlmacen"
                            etiqueta="Almacén de entrega"
                            texto-todos="Selecciona…"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Fecha de emisión"
                        :error="formulario.errors.fecha_emision"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha_emision"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Entrega esperada"
                        :error="formulario.errors.fecha_esperada"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha_esperada"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Notas"
                        :error="formulario.errors.notas"
                        opcional
                        class="sm:col-span-2 lg:col-span-4"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.notas"
                            rows="2"
                            maxlength="2000"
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
                            Líneas
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Costo unitario en pesos por unidad del artículo, sin
                            impuestos.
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
                        Agregar línea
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
                                )
                            "
                            requerido
                        >
                            <SelectorArticulo
                                :id="id"
                                :model-value="linea.articulo"
                                :proveedor-id="formulario.proveedor_id"
                                :invalido="invalido"
                                :described-by="describedBy"
                                @update:model-value="
                                    (articulo) =>
                                        alElegirArticulo(linea, articulo)
                                "
                            />
                            <Input
                                v-model="linea.descripcion"
                                maxlength="200"
                                placeholder="Descripción (opcional; por omisión, el nombre del artículo)"
                                :aria-label="`Descripción de la línea ${indice + 1}`"
                                :class="claseInput"
                            />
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
                            etiqueta="Costo unitario"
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
                                :title="'Importe estimado sin impuestos'"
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

            <div class="flex gap-2">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="
                        formulario.processing || proveedores.length === 0
                    "
                >
                    <Spinner v-if="formulario.processing" />
                    Guardar borrador
                </Button>
                <Button as-child variant="outline" size="sm">
                    <Link :href="orden ? show(orden.id) : index()"
                        >Cancelar</Link
                    >
                </Button>
            </div>
        </form>
    </div>
</template>
