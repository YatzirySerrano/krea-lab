<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import EstadoVacioTienda from '@/components/tienda/EstadoVacioTienda.vue';
import ReferenciaPago from '@/components/tienda/ReferenciaPago.vue';
import type { IntentoPagoCliente } from '@/types/tiendaEnLinea';

/** Mis pagos: referencias pendientes arriba y el historial de intentos de pago. */
const props = defineProps<{ pagos: IntentoPagoCliente[] }>();

const pendientes = computed(() =>
    props.pagos.filter((p) => p.referencia !== null),
);
const historial = computed(() =>
    props.pagos.filter((p) => p.referencia === null),
);
</script>

<template>
    <Head title="Mis pagos" />

    <div class="flex flex-col gap-8">
        <h1 class="font-display text-3xl font-semibold tracking-tight">
            Mis pagos
        </h1>

        <section
            v-if="pendientes.length"
            aria-labelledby="titulo-pendientes"
            class="flex flex-col gap-3"
        >
            <h2 id="titulo-pendientes" class="text-sm font-medium">
                Referencias por pagar
            </h2>
            <div
                v-for="pago in pendientes"
                :key="pago.id"
                class="flex flex-col gap-1"
            >
                <p class="text-sm text-muted-foreground">
                    Pedido {{ pago.pedidoFolio }}
                </p>
                <ReferenciaPago :intento="pago" />
            </div>
        </section>

        <EstadoVacioTienda
            v-if="pagos.length === 0"
            titulo="Aún no tienes pagos"
            descripcion="Los pagos y las referencias de tus pedidos aparecerán aquí."
        />

        <ul
            v-if="historial.length"
            class="divide-y rounded-md border bg-surface text-sm"
        >
            <li v-for="pago in historial" :key="pago.id">
                <Link
                    :href="pago.url"
                    class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-accent/60 focus-visible:bg-accent/60"
                >
                    <span>
                        <span class="block font-medium"
                            >Pedido {{ pago.pedidoFolio }}</span
                        >
                        <span class="block text-muted-foreground"
                            >{{ pago.fecha }} · {{ pago.metodo.etiqueta }}</span
                        >
                    </span>
                    <span class="flex items-center gap-3">
                        <span>{{ pago.estado.etiqueta }}</span>
                        <span class="font-medium tabular-nums">{{
                            formatearCentavos(pago.montoCentavos)
                        }}</span>
                    </span>
                </Link>
            </li>
        </ul>
    </div>
</template>
