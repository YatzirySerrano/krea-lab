<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Printer, Undo2 } from '@lucide/vue';
import { ref } from 'vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import DialogoMotivo from '@/components/finanzas/DialogoMotivo.vue';
import { Button } from '@/components/ui/button';
import { mostrador } from '@/routes/admin/punto-venta';
import { show as sesionShow } from '@/routes/admin/punto-venta/sesiones';
import { cancelar } from '@/routes/admin/punto-venta/tickets';
import type { Emisor } from '@/types/finanzas';
import type {
    LineaTicket,
    PagoTicket,
    TicketDetalle,
} from '@/types/puntoVenta';

/**
 * Ticket de mostrador imprimible a 80 mm. Sin costos ni márgenes: solo precios de venta y pagos.
 */
defineProps<{
    ticket: TicketDetalle;
    lineas: LineaTicket[];
    pagos: PagoTicket[];
    promociones: { nombre: string; descuento_centavos: number }[];
    emisor: Emisor;
    leyenda: string;
    puedeCancelar: boolean;
    cancelada: boolean;
}>();

defineOptions({
    layout: (p: { ticket: { folio: string; sesion_id: number } }) => ({
        breadcrumbs: [
            { title: 'Mostrador', href: mostrador() },
            { title: 'Sesión', href: sesionShow(p.ticket.sesion_id) },
            { title: p.ticket.folio, href: '#' },
        ],
    }),
});

const dialogoCancelar = ref(false);

function imprimir(): void {
    window.print();
}
</script>

<template>
    <Head :title="`Ticket ${ticket.folio}`" />

    <div class="flex flex-1 flex-col items-center px-4 py-6 print:p-0">
        <div
            class="mb-4 flex w-full max-w-[80mm] flex-wrap justify-end gap-2 print:hidden"
        >
            <Button as-child size="sm" variant="outline">
                <Link :href="mostrador()">Nueva venta</Link>
            </Button>
            <Button
                v-if="puedeCancelar"
                type="button"
                size="sm"
                variant="outline"
                class="text-danger-foreground"
                @click="dialogoCancelar = true"
                ><Undo2 />Cancelar venta</Button
            >
            <Button type="button" size="sm" @click="imprimir"
                ><Printer />Imprimir</Button
            >
        </div>

        <article
            class="ticket-80 w-full max-w-[80mm] border bg-background p-3 font-mono text-[11px] leading-snug print:border-0 print:p-0"
        >
            <header class="text-center">
                <p v-if="emisor.nombre_comercial" class="text-sm font-semibold">
                    {{ emisor.nombre_comercial }}
                </p>
                <p v-if="emisor.razon_social">{{ emisor.razon_social }}</p>
                <p v-if="emisor.rfc">RFC {{ emisor.rfc }}</p>
                <p v-if="emisor.domicilio_fiscal">
                    {{ emisor.domicilio_fiscal }}
                </p>
                <p v-if="emisor.telefono">Tel. {{ emisor.telefono }}</p>
            </header>

            <dl class="mt-2 border-t border-dashed pt-2">
                <div class="flex justify-between gap-2">
                    <dt>Ticket</dt>
                    <dd>{{ ticket.folio }}</dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt>Fecha</dt>
                    <dd>{{ ticket.fecha }}</dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt>Caja</dt>
                    <dd>{{ ticket.caja }} · {{ ticket.sesion }}</dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt>Atendió</dt>
                    <dd>{{ ticket.cajero }}</dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt>Cliente</dt>
                    <dd class="text-right">{{ ticket.cliente }}</dd>
                </div>
            </dl>

            <div
                v-if="cancelada"
                class="mt-2 border border-dashed p-1 text-center font-semibold"
            >
                VENTA CANCELADA
                <span
                    v-if="ticket.motivo_cancelacion"
                    class="block font-normal"
                    >{{ ticket.motivo_cancelacion }}</span
                >
            </div>
            <div v-else class="mt-2 print:hidden">
                <IndicadorEstado
                    :etiqueta="ticket.estado_etiqueta"
                    tono="exito"
                />
            </div>

            <table class="mt-2 w-full border-t border-dashed">
                <thead>
                    <tr>
                        <th class="pt-1 text-left font-normal">
                            Cant. Descripción
                        </th>
                        <th class="pt-1 text-right font-normal">Importe</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="l in lineas" :key="l.id" class="align-top">
                        <td class="py-0.5 pr-2">
                            {{ l.cantidad }} × {{ l.descripcion }}
                            <span v-if="l.sku" class="block text-[10px]">{{
                                l.sku
                            }}</span>
                            <span
                                v-if="l.descuento_centavos > 0"
                                class="block text-[10px]"
                                >Desc. −{{
                                    formatearCentavos(l.descuento_centavos)
                                }}</span
                            >
                        </td>
                        <td class="py-0.5 text-right tabular-nums">
                            {{ formatearCentavos(l.total_centavos) }}
                        </td>
                    </tr>
                </tbody>
            </table>

            <dl class="mt-2 border-t border-dashed pt-2">
                <div
                    v-for="p in promociones"
                    :key="p.nombre"
                    class="flex justify-between gap-2"
                >
                    <dt>{{ p.nombre }}</dt>
                    <dd class="tabular-nums">
                        −{{ formatearCentavos(p.descuento_centavos) }}
                    </dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt>Subtotal</dt>
                    <dd class="tabular-nums">
                        {{ formatearCentavos(ticket.subtotal_centavos) }}
                    </dd>
                </div>
                <div class="flex justify-between gap-2">
                    <dt>Impuestos</dt>
                    <dd class="tabular-nums">
                        {{ formatearCentavos(ticket.impuesto_centavos) }}
                    </dd>
                </div>
                <div class="flex justify-between gap-2 text-sm font-semibold">
                    <dt>Total</dt>
                    <dd class="tabular-nums">
                        {{ formatearCentavos(ticket.total_centavos) }}
                    </dd>
                </div>
            </dl>

            <dl class="mt-2 border-t border-dashed pt-2">
                <template v-for="p in pagos" :key="p.id">
                    <div class="flex justify-between gap-2">
                        <dt>
                            {{ p.es_reembolso ? 'Reembolso' : 'Pago' }}
                            {{ p.metodo }}
                            <span v-if="p.referencia"
                                >({{ p.referencia }})</span
                            >
                        </dt>
                        <dd class="tabular-nums">
                            {{ p.es_reembolso ? '−' : ''
                            }}{{ formatearCentavos(p.monto_centavos) }}
                        </dd>
                    </div>
                    <div
                        v-if="p.recibido_centavos !== null"
                        class="flex justify-between gap-2"
                    >
                        <dt>Recibido</dt>
                        <dd class="tabular-nums">
                            {{ formatearCentavos(p.recibido_centavos) }}
                        </dd>
                    </div>
                    <div
                        v-if="p.cambio_centavos > 0"
                        class="flex justify-between gap-2"
                    >
                        <dt>Cambio</dt>
                        <dd class="tabular-nums">
                            {{ formatearCentavos(p.cambio_centavos) }}
                        </dd>
                    </div>
                </template>
            </dl>

            <p class="mt-3 border-t border-dashed pt-2 text-center">
                {{ leyenda }}
            </p>
        </article>

        <DialogoMotivo
            v-if="puedeCancelar"
            v-model:open="dialogoCancelar"
            :ruta="cancelar(ticket.id)"
            :titulo="`¿Cancelar la venta ${ticket.folio}?`"
            descripcion="Se emite una nota de crédito por el total, se reembolsa cada pago por su mismo medio y el inventario regresa al almacén. La venta original no se borra."
            texto-confirmar="Cancelar venta"
        />
    </div>
</template>

<style>
/* Global a propósito: página con nombre (@page ticket) y :has() para no afectar otras impresiones. */
@media print {
    @page ticket {
        size: 80mm auto;
        margin: 3mm;
    }

    body:has(.ticket-80) * {
        visibility: hidden;
    }

    .ticket-80,
    .ticket-80 * {
        visibility: visible;
    }

    body:has(.ticket-80) {
        page: ticket;
    }

    .ticket-80 {
        position: absolute;
        inset: 0 auto auto 0;
        width: 74mm;
        max-width: none;
    }
}
</style>
