<script setup lang="ts">
import { computed } from 'vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import type { IntentoPagoCliente } from '@/types/tiendaEnLinea';

/** Datos para pagar una referencia de tienda (Paynet) o SPEI. Solo muestra lo que devolvió la pasarela. */
const props = defineProps<{ intento: IntentoPagoCliente }>();

const etiquetas: Record<string, string> = {
    referencia: 'Referencia',
    clabe: 'CLABE',
    convenio_cie: 'Convenio CIE',
    referencia_spei: 'Referencia SPEI',
    banco: 'Banco',
};

const datos = computed(() =>
    Object.entries(props.intento.referencia ?? {})
        .filter(([clave, valor]) => clave in etiquetas && valor)
        .map(([clave, valor]) => ({
            clave,
            etiqueta: etiquetas[clave],
            valor: valor as string,
        })),
);
const codigoBarras = computed(
    () => props.intento.referencia?.url_codigo_barras ?? null,
);
</script>

<template>
    <div class="flex flex-col gap-4 rounded-md border bg-surface p-4 text-sm">
        <p
            v-if="intento.simulado"
            class="rounded-sm bg-warning-subtle px-2 py-1 text-xs font-semibold tracking-wide text-warning-foreground uppercase"
        >
            Modo simulado: esta referencia no es real
        </p>
        <dl class="grid gap-2 sm:grid-cols-[auto_1fr] sm:gap-x-6">
            <dt class="text-muted-foreground">Método</dt>
            <dd>{{ intento.metodo.etiqueta }}</dd>
            <dt class="text-muted-foreground">Importe</dt>
            <dd class="font-medium tabular-nums">
                {{ formatearCentavos(intento.montoCentavos) }}
            </dd>
            <template v-for="dato in datos" :key="dato.clave">
                <dt class="text-muted-foreground">{{ dato.etiqueta }}</dt>
                <dd class="font-mono text-base break-all select-all">
                    {{ dato.valor }}
                </dd>
            </template>
            <template v-if="intento.venceEn">
                <dt class="text-muted-foreground">Vence</dt>
                <dd>{{ intento.venceEn }}</dd>
            </template>
        </dl>
        <img
            v-if="codigoBarras && !intento.simulado"
            :src="codigoBarras"
            alt="Código de barras de la referencia de pago"
            class="h-16 w-auto self-start bg-white"
        />
    </div>
</template>
