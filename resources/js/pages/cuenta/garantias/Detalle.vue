<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { formatearCantidad } from '@/components/inventario/formato';
import { tonoPosventa } from '@/components/posventa/estados';
import LineaTiempo from '@/components/posventa/LineaTiempo.vue';
import ListaEvidencias from '@/components/posventa/ListaEvidencias.vue';
import { index } from '@/routes/cuenta/garantias';
import type {
    EventoPosventa,
    EvidenciaPosventa,
    ReclamacionDetalle,
} from '@/types/posventa';

defineProps<{
    reclamacion: ReclamacionDetalle;
    eventos: EventoPosventa[];
    evidencias: EvidenciaPosventa[];
}>();
</script>

<template>
    <Head :title="`Reclamación ${reclamacion.folio}`" />

    <div class="flex flex-col gap-6">
        <header class="space-y-2">
            <Link
                :href="index()"
                class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                ><ArrowLeft class="size-4" />Mis garantías</Link
            >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="font-display text-3xl font-semibold tracking-tight">
                    Reclamación {{ reclamacion.folio }}
                </h1>
                <IndicadorEstado
                    :etiqueta="reclamacion.estado_etiqueta"
                    :tono="tonoPosventa(reclamacion.estado)"
                />
            </div>
            <p class="text-sm text-muted-foreground">
                {{ reclamacion.producto }} ·
                {{ formatearCantidad(reclamacion.cantidad) }} · garantía hasta
                {{ reclamacion.garantia.vence }}
            </p>
        </header>

        <section class="rounded-md border bg-surface text-sm">
            <dl class="divide-y">
                <div class="px-4 py-3">
                    <dt class="text-muted-foreground">Falla reportada</dt>
                    <dd class="whitespace-pre-line">
                        {{ reclamacion.descripcion_falla }}
                    </dd>
                </div>
                <div v-if="reclamacion.diagnostico" class="px-4 py-3">
                    <dt class="text-muted-foreground">Diagnóstico</dt>
                    <dd class="whitespace-pre-line">
                        {{ reclamacion.diagnostico }}
                    </dd>
                </div>
                <div v-if="reclamacion.resolucion" class="px-4 py-3">
                    <dt class="text-muted-foreground">Resolución</dt>
                    <dd>
                        {{ reclamacion.resolucion }}
                        <span
                            v-if="reclamacion.detalle_resolucion"
                            class="block whitespace-pre-line text-muted-foreground"
                            >{{ reclamacion.detalle_resolucion }}</span
                        >
                        <span
                            v-if="reclamacion.nota_credito"
                            class="block text-muted-foreground"
                            >Saldo a favor por
                            {{
                                formatearCentavos(
                                    reclamacion.nota_credito.total_centavos,
                                )
                            }}.</span
                        >
                    </dd>
                </div>
                <div v-if="reclamacion.motivo_rechazo" class="px-4 py-3">
                    <dt class="text-muted-foreground">Motivo del rechazo</dt>
                    <dd>{{ reclamacion.motivo_rechazo }}</dd>
                </div>
            </dl>
        </section>

        <ListaEvidencias :evidencias="evidencias" :compacto="false" />
        <LineaTiempo :eventos="eventos" :compacto="false" />
    </div>
</template>
