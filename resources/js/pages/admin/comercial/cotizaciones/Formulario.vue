<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import SelectorBusqueda from '@/components/comercial/SelectorBusqueda.vue';
import {
    claseInput,
    claseSeccion,
    claseTituloSeccion,
} from '@/components/finanzas/estados';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    clientes as buscarClientes,
    variantes as buscarVariantes,
} from '@/routes/admin/comercial/cotizaciones/buscar';
import {
    create,
    edit,
    index,
    show,
    store,
    update,
} from '@/routes/admin/comercial/cotizaciones';
import type { BreadcrumbItem, OpcionSelector } from '@/types';
import type { ResultadoBusqueda, VarianteBusqueda } from '@/types/comercial';

type LineaFormulario = {
    clave: number;
    variante: VarianteBusqueda | null;
    concepto: string;
    descripcion: string;
    precio: string;
    precio_incluye_impuestos: boolean;
    impuesto_id: string;
    cantidad: string;
    descuento: string;
    /** Respuestas de personalización ya capturadas (JSON); se conservan al editar. */
    personalizacion: string;
};

type CotizacionEdicion = {
    id: number;
    folio: string;
    cliente: ResultadoBusqueda;
    titulo: string;
    descripcion: string | null;
    condiciones: string | null;
    notas_internas: string | null;
    vigente_hasta: string;
    descuento_global: string;
    lineas: (Omit<LineaFormulario, 'clave' | 'personalizacion'> & {
        personalizacion: Record<string, unknown> | null;
    })[];
};

const props = defineProps<{
    cotizacion: CotizacionEdicion | null;
    impuestos: (OpcionSelector & { tasa: string })[];
    conceptos: OpcionSelector[];
    puedeDescontar: boolean;
    politica: { dias_vigencia: number | null; condiciones: string | null };
}>();

defineOptions({
    layout: (p: { cotizacion: { id: number; folio: string } | null }) => ({
        breadcrumbs: (p.cotizacion
            ? [
                  { title: 'Cotizaciones', href: index() },
                  { title: p.cotizacion.folio, href: show(p.cotizacion.id) },
                  { title: 'Editar', href: edit(p.cotizacion.id) },
              ]
            : [
                  { title: 'Cotizaciones', href: index() },
                  { title: 'Nueva cotización', href: create() },
              ]) satisfies BreadcrumbItem[],
    }),
});

let siguienteClave = 0;

function lineaVacia(): LineaFormulario {
    siguienteClave += 1;

    return {
        clave: siguienteClave,
        variante: null,
        concepto: '',
        descripcion: '',
        precio: '',
        precio_incluye_impuestos: true,
        impuesto_id: '',
        cantidad: '1',
        descuento: '',
        personalizacion: '',
    };
}

const formulario = useForm({
    cliente: (props.cotizacion?.cliente ?? null) as ResultadoBusqueda | null,
    titulo: props.cotizacion?.titulo ?? '',
    descripcion: props.cotizacion?.descripcion ?? '',
    condiciones:
        props.cotizacion?.condiciones ?? props.politica.condiciones ?? '',
    notas_internas: props.cotizacion?.notas_internas ?? '',
    vigente_hasta: props.cotizacion?.vigente_hasta ?? '',
    descuento_global: props.cotizacion?.descuento_global ?? '',
    lineas: props.cotizacion
        ? props.cotizacion.lineas.map((linea) => {
              siguienteClave += 1;

              return {
                  ...linea,
                  clave: siguienteClave,
                  personalizacion: linea.personalizacion
                      ? JSON.stringify(linea.personalizacion)
                      : '',
              };
          })
        : [lineaVacia()],
});

function errorDe(clave: string): string | undefined {
    return (formulario.errors as Record<string, string | undefined>)[clave];
}

function guardar(): void {
    formulario
        .transform((datos) => ({
            cliente_id: datos.cliente?.id ?? null,
            titulo: datos.titulo,
            descripcion: datos.descripcion,
            condiciones: datos.condiciones,
            notas_internas: datos.notas_internas,
            vigente_hasta: datos.vigente_hasta || null,
            descuento_global: props.puedeDescontar
                ? datos.descuento_global
                : '',
            lineas: datos.lineas.map((linea) => ({
                variante_producto_id: linea.variante?.id ?? null,
                concepto: linea.variante ? null : linea.concepto,
                descripcion: linea.variante ? null : linea.descripcion,
                precio: linea.variante ? null : linea.precio,
                precio_incluye_impuestos: linea.precio_incluye_impuestos,
                impuesto_id:
                    linea.impuesto_id === '' ? null : linea.impuesto_id,
                cantidad: linea.cantidad,
                descuento: props.puedeDescontar ? linea.descuento : '',
                personalizacion: linea.variante
                    ? linea.personalizacion
                        ? JSON.parse(linea.personalizacion)
                        : null
                    : null,
            })),
        }))
        .submit(props.cotizacion ? update(props.cotizacion.id) : store(), {
            preserveScroll: true,
        });
}
</script>

<template>
    <Head
        :title="cotizacion ? `Editar ${cotizacion.folio}` : 'Nueva cotización'"
    />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="
                cotizacion ? `Editar ${cotizacion.folio}` : 'Nueva cotización'
            "
            descripcion="Se guarda como borrador. Una vez enviada no se edita: se crea una nueva versión. Precios e impuestos los calcula el servidor."
        />

        <form
            class="flex max-w-6xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <section :class="claseSeccion" aria-labelledby="seccion-cliente">
                <h2 id="seccion-cliente" :class="claseTituloSeccion">
                    Cliente
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Cliente"
                        :error="
                            formulario.errors.cliente ?? errorDe('cliente_id')
                        "
                        requerido
                    >
                        <SelectorBusqueda
                            :id="id"
                            v-model="formulario.cliente"
                            :ruta="buscarClientes"
                            :invalido="invalido"
                            :described-by="describedBy"
                            placeholder="Buscar por nombre, correo o teléfono"
                            texto-vacio="Sin clientes activos que coincidan."
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-if="puedeDescontar"
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Descuento global (MXN)"
                        :error="formulario.errors.descuento_global"
                        ayuda="Se prorratea entre las líneas antes de impuestos."
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.descuento_global"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Vigente hasta"
                        :error="formulario.errors.vigente_hasta"
                        :ayuda="
                            politica.dias_vigencia
                                ? `Vacío = ${politica.dias_vigencia} días a partir de hoy.`
                                : 'Obligatoria: no hay vigencia predeterminada configurada.'
                        "
                        :requerido="politica.dias_vigencia === null"
                        :opcional="politica.dias_vigencia !== null"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.vigente_hasta"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        class="sm:col-span-2"
                        etiqueta="Título"
                        :error="formulario.errors.titulo"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.titulo"
                            maxlength="160"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Descripción del proyecto"
                        :error="formulario.errors.descripcion"
                        opcional
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.descripcion"
                            rows="3"
                            maxlength="5000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Condiciones"
                        :error="formulario.errors.condiciones"
                        opcional
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.condiciones"
                            rows="3"
                            maxlength="5000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Notas internas"
                        :error="formulario.errors.notas_internas"
                        opcional
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.notas_internas"
                            rows="2"
                            maxlength="2000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                </div>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-lineas">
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
                            Elige un producto del catálogo o deja la línea sin
                            producto para un proyecto a medida, servicio o
                            envío.
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-7"
                        @click="formulario.lineas.push(lineaVacia())"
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
                        class="grid gap-3 px-4 py-3 md:grid-cols-[minmax(0,2.4fr)_minmax(0,0.8fr)_minmax(0,1fr)_minmax(0,1fr)_auto]"
                    >
                        <div class="flex flex-col gap-2">
                            <CampoFormulario
                                v-slot="{ id, invalido, describedBy }"
                                :etiqueta="`Producto ${indice + 1}`"
                                :error="
                                    errorDe(
                                        `lineas.${indice}.variante_producto_id`,
                                    )
                                "
                                opcional
                            >
                                <SelectorBusqueda
                                    :id="id"
                                    v-model="linea.variante"
                                    :ruta="buscarVariantes"
                                    :invalido="invalido"
                                    :described-by="describedBy"
                                    placeholder="Buscar por nombre o SKU"
                                />
                            </CampoFormulario>
                            <p
                                v-if="linea.variante"
                                class="text-xs text-muted-foreground"
                            >
                                Precio de lista
                                <span data-numerico>{{
                                    formatearCentavos(
                                        linea.variante.precio_centavos,
                                    )
                                }}</span>
                                {{
                                    linea.variante.precio_incluye_impuestos
                                        ? '(incluye impuestos)'
                                        : '(sin impuestos)'
                                }}
                            </p>
                            <div
                                v-else
                                class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]"
                            >
                                <SelectorFiltro
                                    v-model="linea.concepto"
                                    :opciones="conceptos"
                                    :etiqueta="`Concepto de la línea ${indice + 1}`"
                                    texto-todos="Concepto…"
                                />
                                <Input
                                    v-model="linea.descripcion"
                                    maxlength="200"
                                    placeholder="Descripción"
                                    :aria-label="`Descripción de la línea ${indice + 1}`"
                                    :class="claseInput"
                                />
                                <SelectorFiltro
                                    v-model="linea.impuesto_id"
                                    :opciones="impuestos"
                                    :etiqueta="`Impuesto de la línea ${indice + 1}`"
                                    texto-todos="Sin impuesto"
                                    class="sm:col-span-2"
                                />
                                <InputError
                                    :message="
                                        errorDe(`lineas.${indice}.concepto`) ??
                                        errorDe(
                                            `lineas.${indice}.descripcion`,
                                        ) ??
                                        errorDe(`lineas.${indice}.impuesto_id`)
                                    "
                                    class="sm:col-span-2"
                                />
                            </div>
                        </div>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Cantidad"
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
                            v-if="!linea.variante"
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Precio unitario (MXN)"
                            :error="errorDe(`lineas.${indice}.precio`)"
                            requerido
                        >
                            <Input
                                :id="id"
                                v-model="linea.precio"
                                inputmode="decimal"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                            <label
                                class="mt-1 flex items-center gap-2 text-xs text-muted-foreground"
                            >
                                <Checkbox
                                    v-model="linea.precio_incluye_impuestos"
                                />
                                Incluye impuestos
                            </label>
                        </CampoFormulario>
                        <div v-else class="pt-6 text-xs text-muted-foreground">
                            Precio e impuesto del producto.
                        </div>
                        <CampoFormulario
                            v-if="puedeDescontar"
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Descuento (MXN)"
                            :error="errorDe(`lineas.${indice}.descuento`)"
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="linea.descuento"
                                inputmode="decimal"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                        </CampoFormulario>
                        <div v-else />
                        <div class="flex items-start pt-6">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-8"
                                :disabled="formulario.lineas.length === 1"
                                :aria-label="`Quitar línea ${indice + 1}`"
                                @click="formulario.lineas.splice(indice, 1)"
                            >
                                <Trash2 />
                            </Button>
                        </div>
                    </li>
                </ol>
            </section>

            <div class="flex justify-end">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    {{ cotizacion ? 'Guardar cambios' : 'Guardar borrador' }}
                </Button>
            </div>
        </form>
    </div>
</template>
