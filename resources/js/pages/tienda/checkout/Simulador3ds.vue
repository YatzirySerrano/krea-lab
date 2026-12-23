<script setup lang="ts">
import { Head, setLayoutProps, useForm } from '@inertiajs/vue3';
import { formatearCentavos } from '@/components/catalogo/importes';
import AvisoModoSimulado from '@/components/tienda/AvisoModoSimulado.vue';

/** Página del banco simulada para 3D Secure (solo local/testing). */
const props = defineProps<{
    montoCentavos: number;
    orden: string;
    accionUrl: string;
}>();

setLayoutProps({ compra: true });

const form = useForm({ resultado: 'aprobar' });

function resolver(resultado: 'aprobar' | 'rechazar'): void {
    form.resultado = resultado;
    form.post(props.accionUrl);
}
</script>

<template>
    <Head title="Autenticación simulada">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="flex flex-col">
        <AvisoModoSimulado />
        <div class="mx-auto flex w-full max-w-md flex-col gap-6 px-4 py-12">
            <h1 class="text-2xl font-semibold">
                Autenticación 3D Secure (simulada)
            </h1>
            <p class="text-sm text-muted-foreground">
                Orden {{ orden }} ·
                <span class="tabular-nums">{{
                    formatearCentavos(montoCentavos)
                }}</span>
            </p>
            <div class="flex gap-3">
                <button
                    type="button"
                    class="inline-flex h-11 flex-1 items-center justify-center rounded-md bg-foreground px-5 text-sm font-medium text-background"
                    :disabled="form.processing"
                    @click="resolver('aprobar')"
                >
                    Aprobar
                </button>
                <button
                    type="button"
                    class="inline-flex h-11 flex-1 items-center justify-center rounded-md border px-5 text-sm font-medium"
                    :disabled="form.processing"
                    @click="resolver('rechazar')"
                >
                    Rechazar
                </button>
            </div>
        </div>
    </div>
</template>
