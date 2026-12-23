<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { formatearCentavos } from '@/components/catalogo/importes';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import EstadoVacioTienda from '@/components/tienda/EstadoVacioTienda.vue';
import { catalogo } from '@/routes/tienda';
import type { Paginado, PedidoResumenCliente } from '@/types/tiendaEnLinea';

defineProps<{ pedidos: Paginado<PedidoResumenCliente> }>();

function etiquetaEnlace(label: string): string {
    return label.replace(/&laquo;|&raquo;/g, '').trim();
}

function tonoPago(valor: string): 'exito' | 'advertencia' | 'neutro' {
    return valor === 'pagado'
        ? 'exito'
        : valor === 'pendiente'
          ? 'advertencia'
          : 'neutro';
}
</script>

<template>
    <Head title="Mis pedidos" />

    <div class="flex flex-col gap-6">
        <h1 class="font-display text-3xl font-semibold tracking-tight">
            Mis pedidos
        </h1>

        <EstadoVacioTienda
            v-if="pedidos.data.length === 0"
            titulo="Aún no tienes pedidos"
            descripcion="Cuando compres en la tienda en línea, aquí verás el pago, la fabricación y el envío de cada pedido."
        >
            <Link
                :href="catalogo()"
                class="inline-flex h-11 items-center rounded-md border border-input px-4 text-sm outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                >Ver catálogo</Link
            >
        </EstadoVacioTienda>

        <ul v-else class="divide-y rounded-md border bg-surface">
            <li v-for="pedido in pedidos.data" :key="pedido.id">
                <Link
                    :href="pedido.url"
                    class="flex flex-col gap-2 px-4 py-3 text-sm outline-none hover:bg-accent/60 focus-visible:bg-accent/60 sm:flex-row sm:items-center sm:justify-between"
                >
                    <span class="flex flex-col">
                        <span class="font-medium">{{ pedido.folio }}</span>
                        <span class="text-muted-foreground">{{
                            pedido.fecha
                        }}</span>
                    </span>
                    <span class="flex flex-wrap items-center gap-2">
                        <IndicadorEstado
                            :etiqueta="pedido.estado.etiqueta"
                            tono="neutro"
                        />
                        <IndicadorEstado
                            :etiqueta="`Pago: ${pedido.estadoPago.etiqueta}`"
                            :tono="tonoPago(pedido.estadoPago.valor)"
                        />
                        <IndicadorEstado
                            v-if="pedido.envio"
                            :etiqueta="`Envío: ${pedido.envio.estado.etiqueta}`"
                            tono="neutro"
                        />
                        <span class="font-medium tabular-nums">{{
                            formatearCentavos(pedido.totalCentavos)
                        }}</span>
                    </span>
                </Link>
            </li>
        </ul>

        <nav
            v-if="pedidos.last_page > 1"
            aria-label="Paginación"
            class="flex flex-wrap gap-2 text-sm"
        >
            <template v-for="enlace in pedidos.links" :key="enlace.label">
                <Link
                    v-if="enlace.url"
                    :href="enlace.url"
                    class="inline-flex h-11 min-w-11 items-center justify-center rounded-md border px-3 outline-none focus-visible:ring-2 focus-visible:ring-ring md:h-9 md:min-w-9"
                    :class="
                        enlace.active ? 'bg-foreground text-background' : ''
                    "
                    :aria-current="enlace.active ? 'page' : undefined"
                    >{{ etiquetaEnlace(enlace.label) }}</Link
                >
            </template>
        </nav>
    </div>
</template>
