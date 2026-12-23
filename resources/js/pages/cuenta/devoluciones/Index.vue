<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import { tonoPosventa } from '@/components/posventa/estados';
import { Button } from '@/components/ui/button';
import { create, show } from '@/routes/cuenta/devoluciones';
import type { DevolucionFila } from '@/types/posventa';

defineProps<{
    devoluciones: DevolucionFila[];
    politica: { dias_ventana: number | null; texto: string | null };
}>();
</script>

<template>
    <Head title="Mis devoluciones" />

    <div class="flex flex-col gap-6">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div class="space-y-1">
                <h1 class="font-display text-3xl font-semibold tracking-tight">
                    Mis devoluciones
                </h1>
                <p
                    v-if="politica.dias_ventana !== null"
                    class="text-sm text-muted-foreground"
                >
                    Puedes solicitar una devolución hasta
                    {{ politica.dias_ventana }} días después de recibir tu
                    pedido.
                </p>
            </div>
            <Button v-if="politica.dias_ventana !== null" as-child>
                <Link :href="create()">Solicitar devolución</Link>
            </Button>
        </header>

        <p
            v-if="politica.dias_ventana === null"
            class="rounded-md border bg-surface px-4 py-3 text-sm text-muted-foreground"
        >
            Por el momento las devoluciones se atienden directamente con nuestro
            equipo de atención.
        </p>

        <details
            v-if="politica.texto"
            class="rounded-md border bg-surface px-4 py-3 text-sm"
        >
            <summary class="cursor-pointer font-medium">
                Política de devoluciones
            </summary>
            <p class="mt-2 whitespace-pre-line text-muted-foreground">
                {{ politica.texto }}
            </p>
        </details>

        <ul class="divide-y rounded-md border bg-surface">
            <li v-for="devolucion in devoluciones" :key="devolucion.id">
                <Link
                    :href="show(devolucion.id)"
                    class="group flex items-center justify-between gap-3 px-4 py-3 text-sm transition-colors duration-(--duracion-rapida) outline-none hover:bg-accent/60 focus-visible:bg-accent/60"
                >
                    <span>
                        <span class="block font-medium"
                            >{{ devolucion.folio }} · compra
                            {{ devolucion.venta }}</span
                        >
                        <span class="block text-muted-foreground"
                            >{{ devolucion.motivo }} ·
                            {{ devolucion.fecha }}</span
                        >
                    </span>
                    <span class="flex items-center gap-3">
                        <IndicadorEstado
                            :etiqueta="devolucion.estado_etiqueta"
                            :tono="tonoPosventa(devolucion.estado)"
                        />
                        <ArrowRight
                            class="size-4 text-muted-foreground transition-transform duration-(--duracion-rapida) group-hover:translate-x-0.5"
                        />
                    </span>
                </Link>
            </li>
            <li
                v-if="devoluciones.length === 0"
                class="px-4 py-6 text-center text-sm text-muted-foreground"
            >
                No tienes devoluciones.
            </li>
        </ul>
    </div>
</template>
