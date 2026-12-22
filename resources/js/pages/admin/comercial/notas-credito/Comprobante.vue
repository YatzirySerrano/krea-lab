<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { formatearCentavos } from '@/components/catalogo/importes';
import ComprobanteImpreso from '@/components/finanzas/ComprobanteImpreso.vue';
import { formatearCantidad } from '@/components/inventario/formato';
import { index, show } from '@/routes/admin/comercial/notas-credito';
import { show as ventaShow } from '@/routes/admin/comercial/ventas';
import type { BreadcrumbItem } from '@/types';
import type { Emisor } from '@/types/finanzas';

defineProps<{
    nota: {
        id: number;
        folio: string;
        fecha: string | null;
        motivo: string;
        descripcion: string | null;
        venta: { id: number; folio: string };
        cliente: {
            nombre: string;
            rfc: string | null;
            razon_social: string | null;
        } | null;
        subtotal_centavos: number;
        impuesto_centavos: number;
        total_centavos: number;
    };
    lineas: {
        id: number;
        descripcion: string;
        cantidad: string;
        subtotal_centavos: number;
        impuesto_centavos: number;
        total_centavos: number;
        reingresa_inventario: boolean;
        revendible: boolean;
    }[];
    reembolsos: { id: number; pago: string; monto_centavos: number }[];
    emisor: Emisor;
    leyenda: string;
}>();

defineOptions({
    layout: (p: { nota: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Notas de crédito', href: index() },
            { title: p.nota.folio, href: show(p.nota.id) },
        ] satisfies BreadcrumbItem[],
    }),
});
</script>

<template>
    <Head :title="`Nota de crédito ${nota.folio}`" />

    <ComprobanteImpreso
        titulo="Nota de crédito"
        :folio="nota.folio"
        :fecha="nota.fecha"
        :emisor="emisor"
        :leyenda="leyenda"
    >
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <p class="text-xs text-muted-foreground">Cliente</p>
                <p>
                    {{
                        nota.cliente?.razon_social ||
                        nota.cliente?.nombre ||
                        'Público en general'
                    }}
                </p>
                <p v-if="nota.cliente?.rfc" class="font-mono text-xs">
                    RFC {{ nota.cliente.rfc }}
                </p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">
                    Venta de origen · motivo
                </p>
                <p>
                    <Link
                        :href="ventaShow(nota.venta.id)"
                        class="font-mono hover:underline print:no-underline"
                        >{{ nota.venta.folio }}</Link
                    >
                    · {{ nota.motivo }}
                </p>
                <p
                    v-if="nota.descripcion"
                    class="text-xs text-muted-foreground"
                >
                    {{ nota.descripcion }}
                </p>
            </div>
        </div>
        <table class="w-full text-compacto">
            <thead>
                <tr class="border-b text-left text-xs text-muted-foreground">
                    <th class="py-1.5 font-medium">Concepto</th>
                    <th class="py-1.5 text-right font-medium">Cantidad</th>
                    <th class="py-1.5 text-right font-medium">Subtotal</th>
                    <th class="py-1.5 text-right font-medium">Impuestos</th>
                    <th class="py-1.5 text-right font-medium">Total</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="linea in lineas" :key="linea.id" class="border-b">
                    <td class="py-1.5">
                        {{ linea.descripcion }}
                        <span
                            v-if="linea.reingresa_inventario"
                            class="block text-xs text-muted-foreground"
                        >
                            {{
                                linea.revendible
                                    ? 'Reingresa al inventario'
                                    : 'Reingresa y se da de baja como merma'
                            }}
                        </span>
                    </td>
                    <td class="py-1.5 text-right tabular-nums">
                        {{ formatearCantidad(linea.cantidad) }}
                    </td>
                    <td class="py-1.5 text-right tabular-nums">
                        {{ formatearCentavos(linea.subtotal_centavos) }}
                    </td>
                    <td class="py-1.5 text-right tabular-nums">
                        {{ formatearCentavos(linea.impuesto_centavos) }}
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
                    {{ formatearCentavos(nota.subtotal_centavos) }}
                </dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-muted-foreground">Impuestos</dt>
                <dd class="tabular-nums">
                    {{ formatearCentavos(nota.impuesto_centavos) }}
                </dd>
            </div>
            <div class="flex justify-between font-medium">
                <dt>Total</dt>
                <dd class="tabular-nums">
                    {{ formatearCentavos(nota.total_centavos) }}
                </dd>
            </div>
        </dl>
        <p v-if="reembolsos.length > 0" class="text-xs text-muted-foreground">
            Reembolsado:
            {{
                reembolsos
                    .map(
                        (r) =>
                            `${r.pago} ${formatearCentavos(r.monto_centavos)}`,
                    )
                    .join(', ')
            }}
        </p>
    </ComprobanteImpreso>
</template>
