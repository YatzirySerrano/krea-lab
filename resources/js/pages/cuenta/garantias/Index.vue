<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { ref } from 'vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import { tonoPosventa } from '@/components/posventa/estados';
import FormularioReclamacion from '@/components/posventa/FormularioReclamacion.vue';
import { Button } from '@/components/ui/button';
import { show, store } from '@/routes/cuenta/garantias';
import type { GarantiaFila, ReclamacionFila } from '@/types/posventa';

defineProps<{
    garantias: GarantiaFila[];
    reclamaciones: ReclamacionFila[];
    politica: string | null;
}>();

const elegida = ref<GarantiaFila | null>(null);
</script>

<template>
    <Head title="Mis garantías" />

    <div class="flex flex-col gap-6">
        <header class="space-y-1">
            <h1 class="font-display text-3xl font-semibold tracking-tight">
                Mis garantías
            </h1>
            <p class="text-sm text-muted-foreground">
                Productos cubiertos por garantía y el seguimiento de tus
                reclamaciones.
            </p>
        </header>

        <details
            v-if="politica"
            class="rounded-md border bg-surface px-4 py-3 text-sm"
        >
            <summary class="cursor-pointer font-medium">
                Política de garantías
            </summary>
            <p class="mt-2 whitespace-pre-line text-muted-foreground">
                {{ politica }}
            </p>
        </details>

        <section class="rounded-md border bg-surface text-sm">
            <h2 class="border-b px-4 py-2.5 font-medium">
                Productos cubiertos
            </h2>
            <ul class="divide-y">
                <li
                    v-for="garantia in garantias"
                    :key="garantia.id"
                    class="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                >
                    <span>
                        <span class="block font-medium">{{
                            garantia.descripcion
                        }}</span>
                        <span class="block text-muted-foreground"
                            >Compra {{ garantia.venta }} ·
                            {{
                                garantia.vigente
                                    ? `vigente hasta ${garantia.vence}`
                                    : `venció el ${garantia.vence}`
                            }}</span
                        >
                        <span
                            v-if="garantia.cobertura"
                            class="block text-xs text-muted-foreground"
                            >{{ garantia.cobertura }}</span
                        >
                    </span>
                    <Button
                        v-if="garantia.reclamable"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="min-h-11 md:min-h-0"
                        @click="elegida = garantia"
                    >
                        Reportar una falla
                    </Button>
                </li>
                <li
                    v-if="garantias.length === 0"
                    class="px-4 py-6 text-center text-muted-foreground"
                >
                    No tienes productos con garantía.
                </li>
            </ul>
        </section>

        <section
            v-if="elegida"
            class="rounded-md border bg-surface p-4"
            aria-label="Reportar una falla"
        >
            <FormularioReclamacion
                :key="elegida.id"
                :garantia="elegida"
                :ruta="store()"
            />
        </section>

        <section class="rounded-md border bg-surface text-sm">
            <h2 class="border-b px-4 py-2.5 font-medium">Mis reclamaciones</h2>
            <ul class="divide-y">
                <li v-for="reclamacion in reclamaciones" :key="reclamacion.id">
                    <Link
                        :href="show(reclamacion.id)"
                        class="group flex items-center justify-between gap-3 px-4 py-3 transition-colors duration-(--duracion-rapida) outline-none hover:bg-accent/60 focus-visible:bg-accent/60"
                    >
                        <span>
                            <span class="block font-medium">{{
                                reclamacion.folio
                            }}</span>
                            <span class="block text-muted-foreground"
                                >{{ reclamacion.producto }} ·
                                {{ reclamacion.fecha }}</span
                            >
                        </span>
                        <span class="flex items-center gap-3">
                            <IndicadorEstado
                                :etiqueta="reclamacion.estado_etiqueta"
                                :tono="tonoPosventa(reclamacion.estado)"
                            />
                            <ArrowRight
                                class="size-4 text-muted-foreground transition-transform duration-(--duracion-rapida) group-hover:translate-x-0.5"
                            />
                        </span>
                    </Link>
                </li>
                <li
                    v-if="reclamaciones.length === 0"
                    class="px-4 py-6 text-center text-muted-foreground"
                >
                    No tienes reclamaciones.
                </li>
            </ul>
        </section>
    </div>
</template>
