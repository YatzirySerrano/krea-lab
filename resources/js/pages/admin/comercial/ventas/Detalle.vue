<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { FileMinus, Printer } from '@lucide/vue';
import { computed, ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import {
    claseInput,
    claseSeccion,
    claseTituloSeccion,
    tonoEstado,
} from '@/components/finanzas/estados';
import {
    formatearCantidad,
    nuevaClaveIdempotencia,
} from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { show as notaShow } from '@/routes/admin/comercial/notas-credito';
import { show as pedidoShow } from '@/routes/admin/comercial/pedidos';
import { comprobante, index, show } from '@/routes/admin/comercial/ventas';
import { store as guardarNotaCredito } from '@/routes/admin/comercial/ventas/notas-credito';
import { show as documentoShow } from '@/routes/admin/finanzas/documentos';
import type { BreadcrumbItem, ColumnaTabla, OpcionSelector } from '@/types';
import type { LineaVentaDetalle, VentaDetalle } from '@/types/comercial';
import type { DocumentoFila } from '@/types/finanzas';

const props = defineProps<{
    venta: VentaDetalle;
    lineas: LineaVentaDetalle[];
    documento: DocumentoFila | null;
    notas: {
        id: number;
        folio: string;
        fecha: string | null;
        motivo: string;
        total_centavos: number;
    }[];
    motivos: OpcionSelector[];
    permisos: { nota_credito: boolean };
    verCostos: boolean;
    verMargen: boolean;
}>();

defineOptions({
    layout: (p: { venta: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Ventas', href: index() },
            { title: p.venta.folio, href: show(p.venta.id) },
        ] satisfies BreadcrumbItem[],
    }),
});

const columnas = computed<ColumnaTabla[]>(() => [
    { clave: 'descripcion', titulo: 'Concepto' },
    { clave: 'cantidad', titulo: 'Cantidad', alineacion: 'derecha' },
    {
        clave: 'precio_unitario_centavos',
        titulo: 'Precio',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'descuento_centavos',
        titulo: 'Descuento',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'subtotal_centavos', titulo: 'Subtotal', alineacion: 'derecha' },
    ...(props.verCostos
        ? [
              {
                  clave: 'costo_centavos',
                  titulo: 'Costo',
                  alineacion: 'derecha' as const,
              },
          ]
        : []),
    ...(props.verMargen
        ? [
              {
                  clave: 'margen',
                  titulo: 'Margen',
                  alineacion: 'derecha' as const,
              },
          ]
        : []),
    { clave: 'total_centavos', titulo: 'Total', alineacion: 'derecha' },
]);

const dialogoNota = ref(false);
const formulario = useForm({
    motivo: 'devolucion',
    descripcion: '',
    lineas: [] as {
        linea_venta_id: number;
        cantidad: string;
        importe: string;
        revendible: boolean;
    }[],
    clave_idempotencia: '',
});

function abrirNota(): void {
    formulario.reset();
    formulario.clearErrors();
    formulario.lineas = props.lineas.map((l) => ({
        linea_venta_id: l.id,
        cantidad: '',
        importe: '',
        revendible: true,
    }));
    formulario.clave_idempotencia = nuevaClaveIdempotencia();
    dialogoNota.value = true;
}

function guardarNota(): void {
    formulario.submit(guardarNotaCredito(props.venta.id), {
        preserveScroll: true,
        onSuccess: () => (dialogoNota.value = false),
    });
}

const errorNota = computed(
    () =>
        Object.entries(
            formulario.errors as Record<string, string | undefined>,
        ).find(([c, v]) => c !== 'descripcion' && v)?.[1],
);
</script>

<template>
    <Head :title="`Venta ${venta.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="`Venta ${venta.folio}`">
            <template #default>
                <span class="text-compacto text-muted-foreground">
                    {{ venta.fecha }} · {{ venta.canal }} ·
                    {{ venta.cliente?.nombre ?? 'Público en general' }}
                </span>
            </template>
            <template #acciones>
                <Button as-child variant="outline" size="sm">
                    <Link :href="comprobante(venta.id)"
                        ><Printer />Comprobante</Link
                    >
                </Button>
                <Button
                    v-if="permisos.nota_credito"
                    type="button"
                    size="sm"
                    @click="abrirNota"
                >
                    <FileMinus />
                    Nota de crédito
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <section :class="claseSeccion" aria-labelledby="seccion-lineas">
                <h2 id="seccion-lineas" :class="claseTituloSeccion">Líneas</h2>
                <DataTable
                    :columnas="columnas"
                    :filas="lineas"
                    etiqueta="Líneas de la venta"
                >
                    <template #celda-descripcion="{ fila }">
                        {{ fila.descripcion }}
                        <span
                            v-if="fila.sku"
                            class="block font-mono text-xs text-muted-foreground"
                            >{{ fila.sku }}</span
                        >
                    </template>
                    <template #celda-cantidad="{ fila }">{{
                        formatearCantidad(fila.cantidad)
                    }}</template>
                    <template #celda-precio_unitario_centavos="{ fila }">{{
                        formatearCentavos(fila.precio_unitario_centavos)
                    }}</template>
                    <template #celda-descuento_centavos="{ fila }">{{
                        formatearCentavos(fila.descuento_centavos)
                    }}</template>
                    <template #celda-subtotal_centavos="{ fila }">{{
                        formatearCentavos(fila.subtotal_centavos)
                    }}</template>
                    <template #celda-costo_centavos="{ fila }">{{
                        formatearCentavos(fila.costo_centavos)
                    }}</template>
                    <template #celda-margen="{ fila }">{{
                        fila.margen === null || fila.margen === undefined
                            ? '—'
                            : `${fila.margen} %`
                    }}</template>
                    <template #celda-total_centavos="{ fila }">{{
                        formatearCentavos(fila.total_centavos)
                    }}</template>
                </DataTable>
                <dl
                    class="flex flex-col items-end gap-1 border-t px-4 py-3 text-compacto"
                    aria-label="Totales de la venta"
                >
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Importe bruto</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{
                                formatearCentavos(venta.importe_bruto_centavos)
                            }}
                        </dd>
                    </div>
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Descuentos</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(venta.descuento_centavos) }}
                        </dd>
                    </div>
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Subtotal</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(venta.subtotal_centavos) }}
                        </dd>
                    </div>
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Impuestos</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(venta.impuesto_centavos) }}
                        </dd>
                    </div>
                    <div class="flex gap-6 font-medium">
                        <dt>Total</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(venta.total_centavos) }}
                        </dd>
                    </div>
                </dl>
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section :class="claseSeccion" aria-labelledby="seccion-cobro">
                    <h2 id="seccion-cobro" :class="claseTituloSeccion">
                        Cuenta por cobrar
                    </h2>
                    <dl
                        v-if="documento"
                        class="grid gap-3 p-4 text-compacto sm:grid-cols-3"
                    >
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Documento
                            </dt>
                            <dd>
                                <Link
                                    :href="documentoShow(documento.id)"
                                    class="font-mono hover:underline"
                                    >{{ documento.folio }}</Link
                                >
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Estado
                            </dt>
                            <dd>
                                <IndicadorEstado
                                    :etiqueta="documento.estado_etiqueta"
                                    :tono="tonoEstado(documento.estado)"
                                />
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">Saldo</dt>
                            <dd data-numerico>
                                {{
                                    formatearCentavos(documento.saldo_centavos)
                                }}
                            </dd>
                        </div>
                        <div v-if="venta.pedido">
                            <dt class="text-xs text-muted-foreground">
                                Pedido
                            </dt>
                            <dd>
                                <Link
                                    :href="pedidoShow(venta.pedido.id)"
                                    class="font-mono hover:underline"
                                    >{{ venta.pedido.folio }}</Link
                                >
                            </dd>
                        </div>
                    </dl>
                    <p v-else class="p-4 text-compacto text-muted-foreground">
                        Sin documento de cobro.
                    </p>
                </section>

                <section :class="claseSeccion" aria-labelledby="seccion-notas">
                    <h2 id="seccion-notas" :class="claseTituloSeccion">
                        Notas de crédito
                    </h2>
                    <ul class="divide-y text-compacto">
                        <li
                            v-for="nota in notas"
                            :key="nota.id"
                            class="flex justify-between gap-2 px-4 py-2"
                        >
                            <Link
                                :href="notaShow(nota.id)"
                                class="font-mono hover:underline"
                                >{{ nota.folio }}</Link
                            >
                            <span class="text-muted-foreground"
                                >{{ nota.motivo }} · {{ nota.fecha }}</span
                            >
                            <span data-numerico>{{
                                formatearCentavos(nota.total_centavos)
                            }}</span>
                        </li>
                        <li
                            v-if="notas.length === 0"
                            class="px-4 py-3 text-muted-foreground"
                        >
                            Sin notas de crédito.
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoNota"
            titulo="Nota de crédito"
            descripcion="Reduce la venta neta y la cuenta por cobrar. El reembolso de dinero, si procede, se registra desde el pago."
            texto-confirmar="Registrar nota"
            :procesando="formulario.processing"
            @confirmar="guardarNota"
        >
            <div class="grid gap-3">
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Motivo"
                    :error="formulario.errors.motivo"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.motivo"
                        :opciones="motivos"
                        etiqueta="Motivo"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <ul class="flex flex-col gap-2">
                    <li
                        v-for="(linea, indice) in formulario.lineas"
                        :key="linea.linea_venta_id"
                        class="grid grid-cols-[minmax(0,1fr)_7rem] items-center gap-3"
                    >
                        <span class="text-compacto">
                            {{ lineas[indice]?.descripcion }}
                            <span class="block text-xs text-muted-foreground">
                                {{
                                    formatearCantidad(
                                        lineas[indice]?.cantidad ?? '0',
                                    )
                                }}
                                ·
                                {{
                                    formatearCentavos(
                                        lineas[indice]?.total_centavos,
                                    )
                                }}
                            </span>
                            <label
                                v-if="formulario.motivo === 'devolucion'"
                                class="mt-1 flex items-center gap-2 text-xs"
                            >
                                <Checkbox v-model="linea.revendible" />
                                Revendible (vuelve al inventario)
                            </label>
                        </span>
                        <Input
                            v-if="formulario.motivo === 'devolucion'"
                            v-model="linea.cantidad"
                            inputmode="decimal"
                            placeholder="Cantidad"
                            :aria-label="`Cantidad devuelta de ${lineas[indice]?.descripcion}`"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                        <Input
                            v-else
                            v-model="linea.importe"
                            inputmode="decimal"
                            placeholder="Importe"
                            :aria-label="`Importe con impuestos para ${lineas[indice]?.descripcion}`"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </li>
                </ul>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Descripción"
                    :error="formulario.errors.descripcion"
                    requerido
                >
                    <Textarea
                        :id="id"
                        v-model="formulario.descripcion"
                        rows="2"
                        maxlength="500"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="md:text-compacto"
                    />
                </CampoFormulario>
                <p v-if="errorNota" class="text-xs text-danger-foreground">
                    {{ errorNota }}
                </p>
            </div>
        </DialogoConfirmacion>
    </div>
</template>
