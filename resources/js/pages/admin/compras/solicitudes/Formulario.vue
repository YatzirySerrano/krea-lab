<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { articuloParaSelector } from '@/components/compras/articulos';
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
} from '@/routes/admin/compras/solicitudes';
import type { BreadcrumbItem, OpcionSelector } from '@/types';
import type { SolicitudCompraEdicion } from '@/types/compras';
import type {
    ArticuloResumen,
    OpcionSelectorAlmacen,
} from '@/types/inventario';

type LineaFormulario = {
    clave: number;
    articulo: ArticuloResumen | null;
    cantidad: string;
    notas: string;
};

const props = defineProps<{
    solicitud: SolicitudCompraEdicion | null;
    almacenes: OpcionSelectorAlmacen[];
    fechaHoy: string;
}>();

defineOptions({
    layout: (paginaProps: {
        solicitud: { id: number; folio: string } | null;
    }) => ({
        breadcrumbs: (paginaProps.solicitud
            ? [
                  { title: 'Solicitudes de compra', href: index() },
                  {
                      title: paginaProps.solicitud.folio,
                      href: show(paginaProps.solicitud.id),
                  },
                  { title: 'Editar', href: edit(paginaProps.solicitud.id) },
              ]
            : [
                  { title: 'Solicitudes de compra', href: index() },
                  { title: 'Nueva solicitud', href: create() },
              ]) satisfies BreadcrumbItem[],
    }),
});

let siguienteClave = 0;

function lineaVacia(): LineaFormulario {
    siguienteClave += 1;

    return { clave: siguienteClave, articulo: null, cantidad: '', notas: '' };
}

const lineasIniciales: LineaFormulario[] = props.solicitud
    ? props.solicitud.lineas.map((linea) => {
          siguienteClave += 1;

          return {
              clave: siguienteClave,
              articulo: articuloParaSelector(linea.articulo),
              cantidad: linea.cantidad,
              notas: linea.notas ?? '',
          };
      })
    : [lineaVacia()];

const formulario = useForm({
    almacen_id:
        props.solicitud?.almacen_id ??
        props.almacenes.find((almacen) => almacen.es_predeterminado)?.valor ??
        '',
    fecha_requerida: props.solicitud?.fecha_requerida ?? '',
    justificacion: props.solicitud?.justificacion ?? '',
    lineas: lineasIniciales,
});

const opcionesAlmacen = computed<OpcionSelector[]>(() =>
    props.almacenes.map(({ valor, etiqueta }) => ({ valor, etiqueta })),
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

function guardar(): void {
    formulario
        .transform((datos) => ({
            ...datos,
            lineas: datos.lineas.map((linea) => ({
                articulo_inventario_id: linea.articulo?.id ?? null,
                cantidad: linea.cantidad,
                notas: linea.notas,
            })),
        }))
        .submit(props.solicitud ? update(props.solicitud.id) : store(), {
            preserveScroll: true,
        });
}

const claseInput = 'h-8 md:text-compacto';
</script>

<template>
    <Head
        :title="
            solicitud
                ? `Editar ${solicitud.folio}`
                : 'Nueva solicitud de compra'
        "
    />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="
                solicitud
                    ? `Editar ${solicitud.folio}`
                    : 'Nueva solicitud de compra'
            "
            descripcion="Se guarda como borrador. Indica qué se necesita y en qué cantidad; los precios se obtienen después con cotizaciones o en la orden."
        />

        <form
            class="flex max-w-5xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <Aviso v-if="almacenes.length === 0" tono="advertencia">
                No hay almacenes activos. Registra un almacén antes de crear
                solicitudes de compra.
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
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Almacén destino"
                        :error="formulario.errors.almacen_id"
                        requerido
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="formulario.almacen_id"
                            :opciones="opcionesAlmacen"
                            etiqueta="Almacén destino"
                            texto-todos="Selecciona…"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Requerida para"
                        :error="formulario.errors.fecha_requerida"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha_requerida"
                            type="date"
                            :min="fechaHoy"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Justificación"
                        :error="formulario.errors.justificacion"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.justificacion"
                            rows="3"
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
                            Artículos solicitados
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Cantidad en la unidad del artículo. Cada artículo
                            una sola vez.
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
                        class="grid gap-3 px-4 py-3 md:grid-cols-[minmax(0,2.4fr)_minmax(0,1fr)_minmax(0,1.6fr)_auto]"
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
                                v-model="linea.articulo"
                                :almacen-id="formulario.almacen_id"
                                :excluir="
                                    articulosElegidos.filter(
                                        (elegido) =>
                                            elegido !== linea.articulo?.id,
                                    )
                                "
                                :invalido="invalido"
                                :described-by="describedBy"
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
                            etiqueta="Notas"
                            :error="errorDe(`lineas.${indice}.notas`)"
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="linea.notas"
                                maxlength="500"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="claseInput"
                            />
                        </CampoFormulario>
                        <div class="flex items-end justify-end">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7"
                                :disabled="formulario.lineas.length === 1"
                                :aria-label="`Quitar artículo ${indice + 1}`"
                                @click="quitarLinea(indice)"
                            >
                                <Trash2 />
                            </Button>
                        </div>
                    </li>
                </ol>
            </section>

            <div class="flex gap-2">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing || almacenes.length === 0"
                >
                    <Spinner v-if="formulario.processing" />
                    Guardar borrador
                </Button>
                <Button as-child variant="outline" size="sm">
                    <Link :href="solicitud ? show(solicitud.id) : index()"
                        >Cancelar</Link
                    >
                </Button>
            </div>
        </form>
    </div>
</template>
