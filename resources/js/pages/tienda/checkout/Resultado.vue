<script setup lang="ts">
import { Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import { computed } from 'vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import AvisoModoSimulado from '@/components/tienda/AvisoModoSimulado.vue';
import ReferenciaPago from '@/components/tienda/ReferenciaPago.vue';
import type {
    IntentoPagoCliente,
    PedidoResumenCliente,
} from '@/types/tiendaEnLinea';

/**
 * Resultado del pago. El estado lo consulta el servidor a la pasarela (nunca se infiere de la redirección).
 * En modo simulado se puede marcar una referencia como pagada para probar el flujo completo.
 */
const props = defineProps<{
    pedido: PedidoResumenCliente;
    intento: IntentoPagoCliente;
    pagoUrl: string;
    simulado: boolean;
    simularPagoUrl?: string | null;
}>();

setLayoutProps({ compra: true });

const estado = computed(() => props.intento.estado.valor);
const titulo = computed(() => {
    switch (estado.value) {
        case 'completado':
            return '¡Gracias! Tu pago está confirmado';
        case 'fallido':
        case 'cancelado':
            return 'El pago no se completó';
        case 'expirado':
            return 'La referencia de pago venció';
        default:
            return props.intento.referencia
                ? 'Tu referencia está lista'
                : 'Estamos confirmando tu pago';
    }
});

function actualizar(): void {
    router.reload({ only: ['pedido', 'intento'] });
}

function simularPago(): void {
    if (props.simularPagoUrl) {
        router.post(props.simularPagoUrl, {}, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="titulo">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="flex flex-col">
        <AvisoModoSimulado v-if="simulado" />

        <div
            class="mx-auto flex w-full max-w-2xl flex-col gap-6 px-4 py-12 sm:px-6"
        >
            <header class="flex flex-col gap-2" aria-live="polite">
                <p class="text-sm text-muted-foreground">
                    Pedido {{ pedido.folio }}
                </p>
                <h1 class="text-3xl font-semibold tracking-tight">
                    {{ titulo }}
                </h1>
                <p class="text-sm">
                    Pago: <strong>{{ intento.estado.etiqueta }}</strong> ·
                    {{ intento.metodo.etiqueta }} ·
                    <span class="tabular-nums">{{
                        formatearCentavos(intento.montoCentavos)
                    }}</span>
                </p>
            </header>

            <ReferenciaPago v-if="intento.referencia" :intento="intento" />

            <div class="flex flex-wrap gap-3">
                <Link
                    :href="pedido.url"
                    class="inline-flex h-11 items-center rounded-md bg-foreground px-5 text-sm font-medium text-background hover:opacity-90"
                    >Ver mi pedido</Link
                >
                <Link
                    v-if="['fallido', 'cancelado', 'expirado'].includes(estado)"
                    :href="pagoUrl"
                    class="inline-flex h-11 items-center rounded-md border px-5 text-sm font-medium"
                    >Intentar de nuevo</Link
                >
                <button
                    v-if="
                        ['pendiente', 'requiere_autenticacion'].includes(estado)
                    "
                    type="button"
                    class="inline-flex h-11 items-center rounded-md border px-5 text-sm font-medium"
                    @click="actualizar"
                >
                    Actualizar estado
                </button>
                <button
                    v-if="simulado && simularPagoUrl"
                    type="button"
                    class="inline-flex h-11 items-center rounded-md border border-warning px-5 text-sm font-medium"
                    @click="simularPago"
                >
                    Simular pago recibido
                </button>
            </div>
        </div>
    </div>
</template>
