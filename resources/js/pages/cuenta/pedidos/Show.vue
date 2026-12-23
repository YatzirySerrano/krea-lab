<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { formatearCentavos } from '@/components/catalogo/importes';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import ReferenciaPago from '@/components/tienda/ReferenciaPago.vue';
import { index as pedidosIndex } from '@/routes/cuenta/pedidos';
import type { PedidoDetalleCliente } from '@/types/tiendaEnLinea';

/** Detalle del pedido para el cliente: estados de pago, fabricación y envío, líneas, pagos e historial. */
defineProps<{
    pedido: PedidoDetalleCliente;
    pagoUrl: string | null;
    comprobanteUrl: string;
}>();

function direccionTexto(d: Record<string, string | null>): string {
    return [
        `${d.calle ?? ''} ${d.numero_exterior ?? ''}${d.numero_interior ? ` int. ${d.numero_interior}` : ''}`.trim(),
        d.colonia,
        d.municipio,
        d.estado,
        d.codigo_postal ? `C.P. ${d.codigo_postal}` : null,
    ]
        .filter(Boolean)
        .join(', ');
}
</script>

<template>
    <Head :title="`Pedido ${pedido.folio}`" />

    <div class="flex flex-col gap-8">
        <header class="flex flex-col gap-2">
            <Link
                :href="pedidosIndex()"
                class="text-sm underline underline-offset-4"
                >Mis pedidos</Link
            >
            <h1 class="font-display text-3xl font-semibold tracking-tight">
                Pedido {{ pedido.folio }}
            </h1>
            <p class="text-sm text-muted-foreground">{{ pedido.fecha }}</p>
            <div class="flex flex-wrap gap-2">
                <IndicadorEstado :etiqueta="pedido.estado.etiqueta" />
                <IndicadorEstado
                    :etiqueta="`Pago: ${pedido.estadoPago.etiqueta}`"
                    :tono="
                        pedido.estadoPago.valor === 'pagado'
                            ? 'exito'
                            : 'advertencia'
                    "
                />
                <IndicadorEstado
                    v-if="pedido.estadoFabricacion.valor !== 'no_requiere'"
                    :etiqueta="`Fabricación: ${pedido.estadoFabricacion.etiqueta}`"
                />
                <IndicadorEstado
                    :etiqueta="`Entrega: ${pedido.estadoEntrega.etiqueta}`"
                />
            </div>
            <div class="flex flex-wrap gap-3 pt-2">
                <Link
                    v-if="pagoUrl"
                    :href="pagoUrl"
                    class="inline-flex h-10 items-center rounded-md bg-foreground px-4 text-sm font-medium text-background"
                    >Pagar pedido</Link
                >
                <a
                    :href="comprobanteUrl"
                    class="inline-flex h-10 items-center rounded-md border px-4 text-sm font-medium"
                    >Comprobante de compra</a
                >
            </div>
        </header>

        <section
            aria-labelledby="titulo-lineas"
            class="rounded-md border bg-surface"
        >
            <h2
                id="titulo-lineas"
                class="border-b px-4 py-2.5 text-sm font-medium"
            >
                Productos
            </h2>
            <ul class="divide-y text-sm">
                <li
                    v-for="linea in pedido.lineas"
                    :key="linea.id"
                    class="flex justify-between gap-3 px-4 py-3"
                >
                    <span class="min-w-0">
                        <span class="block">{{ linea.descripcion }}</span>
                        <span class="block text-muted-foreground"
                            >Cantidad: {{ linea.cantidad }}</span
                        >
                        <span
                            v-for="valor in linea.personalizacion"
                            :key="valor.etiqueta"
                            class="block text-xs text-muted-foreground"
                            >{{ valor.etiqueta }}: {{ valor.valor }}</span
                        >
                    </span>
                    <span class="tabular-nums">{{
                        formatearCentavos(linea.totalCentavos)
                    }}</span>
                </li>
            </ul>
            <dl class="flex flex-col gap-1 border-t px-4 py-3 text-sm">
                <div
                    v-if="pedido.descuentoCentavos > 0"
                    class="flex justify-between"
                >
                    <dt class="text-muted-foreground">Descuento</dt>
                    <dd class="tabular-nums">
                        −{{ formatearCentavos(pedido.descuentoCentavos) }}
                    </dd>
                </div>
                <div class="flex justify-between text-xs text-muted-foreground">
                    <dt>Impuestos incluidos</dt>
                    <dd class="tabular-nums">
                        {{ formatearCentavos(pedido.impuestoCentavos) }}
                    </dd>
                </div>
                <div class="flex justify-between font-medium">
                    <dt>Total</dt>
                    <dd class="tabular-nums">
                        {{ formatearCentavos(pedido.totalCentavos) }}
                    </dd>
                </div>
            </dl>
        </section>

        <section
            v-if="pedido.envio"
            aria-labelledby="titulo-envio"
            class="rounded-md border bg-surface"
        >
            <h2
                id="titulo-envio"
                class="border-b px-4 py-2.5 text-sm font-medium"
            >
                Entrega
            </h2>
            <dl
                class="grid gap-2 px-4 py-3 text-sm sm:grid-cols-[auto_1fr] sm:gap-x-6"
            >
                <dt class="text-muted-foreground">Método</dt>
                <dd>{{ pedido.envio.metodo }}</dd>
                <dt class="text-muted-foreground">Estado</dt>
                <dd>{{ pedido.envio.estado.etiqueta }}</dd>
                <template v-if="pedido.envio.numeroGuia">
                    <dt class="text-muted-foreground">Guía</dt>
                    <dd>
                        {{ pedido.envio.paqueteria }} ·
                        {{ pedido.envio.numeroGuia }}
                        <a
                            v-if="pedido.envio.urlRastreo"
                            :href="pedido.envio.urlRastreo"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="underline underline-offset-4"
                            >Rastrear</a
                        >
                    </dd>
                </template>
                <template v-if="pedido.direccion">
                    <dt class="text-muted-foreground">Dirección</dt>
                    <dd>{{ direccionTexto(pedido.direccion) }}</dd>
                </template>
            </dl>
        </section>

        <section
            v-if="pedido.pagos.length"
            aria-labelledby="titulo-pagos"
            class="flex flex-col gap-3"
        >
            <h2 id="titulo-pagos" class="text-sm font-medium">Pagos</h2>
            <template v-for="pago in pedido.pagos" :key="pago.id">
                <ReferenciaPago v-if="pago.referencia" :intento="pago" />
                <p v-else class="text-sm">
                    {{ pago.fecha }} · {{ pago.metodo.etiqueta }} ·
                    {{ pago.estado.etiqueta }} ·
                    <span class="tabular-nums">{{
                        formatearCentavos(pago.montoCentavos)
                    }}</span>
                </p>
            </template>
        </section>

        <section
            v-if="pedido.historial.length"
            aria-labelledby="titulo-historial"
            class="flex flex-col gap-2"
        >
            <h2 id="titulo-historial" class="text-sm font-medium">Historial</h2>
            <ol class="flex flex-col gap-1 text-sm">
                <li v-for="evento in pedido.historial" :key="evento.id">
                    <span class="text-muted-foreground">{{
                        evento.fecha
                    }}</span>
                    — {{ evento.descripcion }}
                </li>
            </ol>
        </section>
    </div>
</template>
