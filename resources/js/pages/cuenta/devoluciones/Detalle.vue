<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { ref } from 'vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { formatearCantidad } from '@/components/inventario/formato';
import { tonoPosventa } from '@/components/posventa/estados';
import LineaTiempo from '@/components/posventa/LineaTiempo.vue';
import ListaEvidencias from '@/components/posventa/ListaEvidencias.vue';
import { Button } from '@/components/ui/button';
import { cancelar as rutaCancelar, index } from '@/routes/cuenta/devoluciones';
import type {
    DevolucionDetalle,
    EventoPosventa,
    EvidenciaPosventa,
} from '@/types/posventa';

const props = defineProps<{
    devolucion: DevolucionDetalle;
    eventos: EventoPosventa[];
    evidencias: EvidenciaPosventa[];
    puedeCancelar: boolean;
}>();

const dialogo = ref(false);
const procesando = ref(false);

function cancelar(): void {
    router.visit(rutaCancelar(props.devolucion.id), {
        preserveScroll: true,
        onStart: () => (procesando.value = true),
        onFinish: () => {
            procesando.value = false;
            dialogo.value = false;
        },
    });
}
</script>

<template>
    <Head :title="`Devolución ${devolucion.folio}`" />

    <div class="flex flex-col gap-6">
        <header class="space-y-2">
            <Link
                :href="index()"
                class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                ><ArrowLeft class="size-4" />Mis devoluciones</Link
            >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="font-display text-3xl font-semibold tracking-tight">
                    Devolución {{ devolucion.folio }}
                </h1>
                <IndicadorEstado
                    :etiqueta="devolucion.estado_etiqueta"
                    :tono="tonoPosventa(devolucion.estado)"
                />
            </div>
            <p class="text-sm text-muted-foreground">
                Compra {{ devolucion.venta }} · {{ devolucion.motivo }} ·
                solicitada {{ devolucion.fecha }}
            </p>
        </header>

        <p
            v-if="devolucion.motivo_rechazo"
            class="rounded-md border border-danger/40 bg-danger-subtle px-4 py-3 text-sm"
        >
            {{ devolucion.motivo_rechazo }}
        </p>

        <section class="rounded-md border bg-surface text-sm">
            <h2 class="border-b px-4 py-2.5 font-medium">Productos</h2>
            <ul class="divide-y">
                <li
                    v-for="linea in devolucion.lineas"
                    :key="linea.id"
                    class="flex justify-between gap-3 px-4 py-3"
                >
                    <span>{{ linea.descripcion }}</span>
                    <span class="text-right text-muted-foreground">
                        {{ formatearCantidad(linea.cantidad) }}
                        <span
                            v-if="linea.cantidad_recibida !== null"
                            class="block text-xs"
                            >Recibido:
                            {{
                                formatearCantidad(linea.cantidad_recibida)
                            }}</span
                        >
                    </span>
                </li>
            </ul>
            <div v-if="devolucion.resolucion" class="border-t px-4 py-3">
                <p class="font-medium">
                    Resolución: {{ devolucion.resolucion }}
                </p>
                <p v-if="devolucion.nota_credito" class="text-muted-foreground">
                    Saldo a favor por
                    {{
                        formatearCentavos(
                            devolucion.nota_credito.total_centavos,
                        )
                    }}
                    (nota {{ devolucion.nota_credito.folio }}).
                </p>
                <p v-if="devolucion.reembolso" class="text-muted-foreground">
                    Reembolso de
                    {{ formatearCentavos(devolucion.reembolso.monto_centavos) }}
                    a tu método de pago original.
                </p>
            </div>
        </section>

        <ListaEvidencias :evidencias="evidencias" :compacto="false" />
        <LineaTiempo :eventos="eventos" :compacto="false" />

        <div v-if="puedeCancelar">
            <Button type="button" variant="outline" @click="dialogo = true">
                Cancelar solicitud
            </Button>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogo"
            titulo="¿Cancelar tu solicitud?"
            texto-confirmar="Cancelar solicitud"
            texto-cancelar="Volver"
            tono="peligro"
            :procesando="procesando"
            @confirmar="cancelar"
        />
    </div>
</template>
