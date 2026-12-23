<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { formatearCentavos } from '@/components/catalogo/importes';
import type { PedidoDetalleCliente } from '@/types/tiendaEnLinea';

/** Comprobante de compra imprimible. No es un comprobante fiscal (CFDI). */
defineProps<{
    pedido: PedidoDetalleCliente;
    cliente: { nombre: string; correo: string | null };
    cobros: {
        id: number;
        folio: string;
        fecha: string | null;
        metodo: string;
        montoCentavos: number;
    }[];
    emitido: string | null;
    negocio: string;
}>();

function imprimir(): void {
    window.print();
}
</script>

<template>
    <Head :title="`Comprobante ${pedido.folio}`" />

    <article class="flex flex-col gap-6 text-sm print:text-black">
        <header
            class="flex flex-wrap items-start justify-between gap-4 border-b pb-4"
        >
            <div>
                <p class="font-display text-xl font-semibold">{{ negocio }}</p>
                <h1 class="text-lg font-medium">
                    Comprobante de compra · {{ pedido.folio }}
                </h1>
                <p class="text-muted-foreground">
                    Pedido del {{ pedido.fecha }} · emitido {{ emitido }}
                </p>
            </div>
            <button
                type="button"
                class="rounded-md border px-4 py-2 print:hidden"
                @click="imprimir"
            >
                Imprimir
            </button>
        </header>

        <p>
            <span class="text-muted-foreground">Cliente:</span>
            {{ cliente.nombre }}
            <template v-if="cliente.correo"> · {{ cliente.correo }}</template>
        </p>

        <table class="w-full border-collapse">
            <thead>
                <tr class="border-b text-left">
                    <th class="py-2 font-medium">Descripción</th>
                    <th class="py-2 text-right font-medium">Cantidad</th>
                    <th class="py-2 text-right font-medium">Importe</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="linea in pedido.lineas"
                    :key="linea.id"
                    class="border-b align-top"
                >
                    <td class="py-2">{{ linea.descripcion }}</td>
                    <td class="py-2 text-right tabular-nums">
                        {{ linea.cantidad }}
                    </td>
                    <td class="py-2 text-right tabular-nums">
                        {{ formatearCentavos(linea.totalCentavos) }}
                    </td>
                </tr>
            </tbody>
            <tfoot>
                <tr>
                    <td
                        colspan="2"
                        class="py-1 text-right text-muted-foreground"
                    >
                        Impuestos incluidos
                    </td>
                    <td class="py-1 text-right tabular-nums">
                        {{ formatearCentavos(pedido.impuestoCentavos) }}
                    </td>
                </tr>
                <tr>
                    <td colspan="2" class="py-1 text-right font-medium">
                        Total
                    </td>
                    <td class="py-1 text-right font-medium tabular-nums">
                        {{ formatearCentavos(pedido.totalCentavos) }}
                    </td>
                </tr>
            </tfoot>
        </table>

        <section v-if="cobros.length" class="flex flex-col gap-1">
            <h2 class="font-medium">Pagos recibidos</h2>
            <p v-for="cobro in cobros" :key="cobro.id">
                {{ cobro.folio }} · {{ cobro.fecha }} · {{ cobro.metodo }} ·
                <span class="tabular-nums">{{
                    formatearCentavos(cobro.montoCentavos)
                }}</span>
            </p>
        </section>

        <p class="border-t pt-4 text-xs text-muted-foreground">
            Este documento no es un comprobante fiscal digital (CFDI).
        </p>
    </article>
</template>
