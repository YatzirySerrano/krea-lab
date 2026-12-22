<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { formatearCentavos } from '@/components/catalogo/importes';
import ComprobanteImpreso from '@/components/finanzas/ComprobanteImpreso.vue';
import { formatearCantidad } from '@/components/inventario/formato';
import { comprobante, index, show } from '@/routes/admin/comercial/ventas';
import type { BreadcrumbItem } from '@/types';
import type { LineaVentaDetalle, VentaDetalle } from '@/types/comercial';
import type { Emisor } from '@/types/finanzas';

defineProps<{
    venta: VentaDetalle;
    lineas: LineaVentaDetalle[];
    emisor: Emisor;
    leyenda: string;
}>();

defineOptions({
    layout: (p: { venta: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Ventas', href: index() },
            { title: p.venta.folio, href: show(p.venta.id) },
            { title: 'Comprobante', href: comprobante(p.venta.id) },
        ] satisfies BreadcrumbItem[],
    }),
});
</script>

<template>
    <Head :title="`Comprobante ${venta.folio}`" />

    <ComprobanteImpreso
        titulo="Comprobante de venta"
        :folio="venta.folio"
        :fecha="venta.fecha"
        :emisor="emisor"
        :leyenda="leyenda"
    >
        <div>
            <p class="text-xs text-muted-foreground">Cliente</p>
            <p>
                {{
                    venta.cliente?.razon_social ||
                    venta.cliente?.nombre ||
                    'Público en general'
                }}
            </p>
            <p v-if="venta.cliente?.rfc" class="font-mono text-xs">
                RFC {{ venta.cliente.rfc }}
            </p>
            <p v-if="venta.pedido" class="text-xs text-muted-foreground">
                Pedido {{ venta.pedido.folio }}
            </p>
        </div>
        <table class="w-full text-compacto">
            <thead>
                <tr class="border-b text-left text-xs text-muted-foreground">
                    <th class="py-1.5 font-medium">Concepto</th>
                    <th class="py-1.5 text-right font-medium">Cantidad</th>
                    <th class="py-1.5 text-right font-medium">Precio</th>
                    <th class="py-1.5 text-right font-medium">Descuento</th>
                    <th class="py-1.5 text-right font-medium">Importe</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="linea in lineas" :key="linea.id" class="border-b">
                    <td class="py-1.5">{{ linea.descripcion }}</td>
                    <td class="py-1.5 text-right tabular-nums">
                        {{ formatearCantidad(linea.cantidad) }}
                    </td>
                    <td class="py-1.5 text-right tabular-nums">
                        {{ formatearCentavos(linea.precio_unitario_centavos) }}
                    </td>
                    <td class="py-1.5 text-right tabular-nums">
                        {{ formatearCentavos(linea.descuento_centavos) }}
                    </td>
                    <td class="py-1.5 text-right tabular-nums">
                        {{ formatearCentavos(linea.total_centavos) }}
                    </td>
                </tr>
            </tbody>
        </table>
        <dl class="ml-auto flex w-64 flex-col gap-1 text-compacto">
            <div class="flex justify-between">
                <dt class="text-muted-foreground">Subtotal</dt>
                <dd class="tabular-nums">
                    {{ formatearCentavos(venta.subtotal_centavos) }}
                </dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-muted-foreground">Impuestos</dt>
                <dd class="tabular-nums">
                    {{ formatearCentavos(venta.impuesto_centavos) }}
                </dd>
            </div>
            <div class="flex justify-between font-medium">
                <dt>Total</dt>
                <dd class="tabular-nums">
                    {{ formatearCentavos(venta.total_centavos) }}
                </dd>
            </div>
        </dl>
    </ComprobanteImpreso>
</template>
