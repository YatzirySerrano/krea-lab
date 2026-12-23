<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { computed, ref } from 'vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import FormularioDevolucion from '@/components/posventa/FormularioDevolucion.vue';
import { index, store } from '@/routes/cuenta/devoluciones';
import type { OpcionSelector } from '@/types';
import type { VentaDevolvible } from '@/types/posventa';

const props = defineProps<{
    ventas: VentaDevolvible[];
    motivos: OpcionSelector[];
    resoluciones: OpcionSelector[];
    politica: { dias_ventana: number | null; texto: string | null };
}>();

const ventaId = ref(props.ventas[0] ? String(props.ventas[0].id) : '');
const opcionesVentas = computed<OpcionSelector[]>(() =>
    props.ventas.map((v) => ({
        valor: String(v.id),
        etiqueta: `${v.folio} · ${v.fecha ?? ''}`,
    })),
);
const venta = computed(
    () => props.ventas.find((v) => String(v.id) === ventaId.value) ?? null,
);
</script>

<template>
    <Head title="Solicitar devolución" />

    <div class="flex flex-col gap-6">
        <header class="space-y-1">
            <Link
                :href="index()"
                class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                ><ArrowLeft class="size-4" />Mis devoluciones</Link
            >
            <h1 class="font-display text-3xl font-semibold tracking-tight">
                Solicitar devolución
            </h1>
        </header>

        <p
            v-if="politica.dias_ventana === null"
            class="rounded-md border bg-surface px-4 py-3 text-sm text-muted-foreground"
        >
            Por el momento las devoluciones se atienden directamente con nuestro
            equipo de atención.
        </p>
        <p
            v-else-if="ventas.length === 0"
            class="rounded-md border bg-surface px-4 py-3 text-sm text-muted-foreground"
        >
            No tienes compras recibidas en los últimos
            {{ politica.dias_ventana }} días con productos por devolver.
        </p>
        <template v-else>
            <div class="grid gap-1.5 text-sm">
                <span>Compra</span>
                <SelectorFiltro
                    v-model="ventaId"
                    :opciones="opcionesVentas"
                    etiqueta="Compra a devolver"
                    texto-todos="Selecciona una compra"
                />
                <span
                    v-if="venta?.fin_ventana"
                    class="text-xs text-muted-foreground"
                    >Puedes solicitarla hasta {{ venta.fin_ventana }}.</span
                >
            </div>
            <FormularioDevolucion
                v-if="venta"
                :venta="venta"
                :motivos="motivos"
                :resoluciones="resoluciones"
                :ruta="store()"
            />
        </template>
    </div>
</template>
