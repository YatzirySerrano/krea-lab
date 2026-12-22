<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { formatearCentavos } from '@/components/catalogo/importes';
import ComprobanteImpreso from '@/components/finanzas/ComprobanteImpreso.vue';
import { comprobante, index, show } from '@/routes/admin/finanzas/pagos';
import type { BreadcrumbItem } from '@/types';
import type { Emisor, PagoFila } from '@/types/finanzas';

defineProps<{
    pago: PagoFila & { pedido: string | null; contraparte: string | null };
    emisor: Emisor;
    leyenda: string;
}>();

defineOptions({
    layout: (p: { pago: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Pagos', href: index() },
            { title: p.pago.folio, href: show(p.pago.id) },
            { title: 'Comprobante', href: comprobante(p.pago.id) },
        ] satisfies BreadcrumbItem[],
    }),
});
</script>

<template>
    <Head :title="`Comprobante ${pago.folio}`" />

    <ComprobanteImpreso
        :titulo="
            pago.direccion === 'entrada'
                ? 'Recibo de pago'
                : 'Comprobante de egreso'
        "
        :folio="pago.folio"
        :fecha="pago.fecha"
        :emisor="emisor"
        :leyenda="leyenda"
    >
        <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
            <div>
                <dt class="text-xs text-muted-foreground">
                    {{
                        pago.direccion === 'entrada'
                            ? 'Recibimos de'
                            : 'Pagado a'
                    }}
                </dt>
                <dd>{{ pago.contraparte ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-muted-foreground">Concepto</dt>
                <dd>
                    {{ pago.tipo_etiqueta
                    }}{{ pago.pedido ? ` · pedido ${pago.pedido}` : '' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-muted-foreground">Método</dt>
                <dd>{{ pago.metodo_etiqueta }}</dd>
            </div>
            <div>
                <dt class="text-xs text-muted-foreground">Referencia</dt>
                <dd>{{ pago.referencia ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-muted-foreground">Estado</dt>
                <dd>{{ pago.estado_etiqueta }}</dd>
            </div>
            <div>
                <dt class="text-xs text-muted-foreground">Monto</dt>
                <dd class="text-base font-semibold tabular-nums">
                    {{ formatearCentavos(pago.monto_centavos) }} MXN
                </dd>
            </div>
        </dl>
    </ComprobanteImpreso>
</template>
