<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Printer } from '@lucide/vue';
import { formatearCantidad } from '@/components/inventario/formato';
import { formatearHoras } from '@/components/maquinaria/presentacion';
import { Button } from '@/components/ui/button';
import { show } from '@/routes/admin/produccion/ordenes';
import type {
    ConsumoOrdenProduccion,
    OperacionCongelada,
    OrdenProduccionResumen,
} from '@/types/produccion';

/**
 * Hoja de trabajo imprimible para el taller, sin el layout del ERP y sin costos (el servidor no los envía).
 */
defineOptions({ layout: [] });

defineProps<{
    orden: OrdenProduccionResumen;
    consumos: ConsumoOrdenProduccion[];
    operaciones: OperacionCongelada[];
    impresa_en: string | null;
}>();

function imprimir(): void {
    window.print();
}
</script>

<template>
    <div class="hoja mx-auto max-w-4xl bg-background p-6 text-foreground">
        <Head :title="`Hoja de trabajo ${orden.folio}`" />

        <div
            class="no-imprimir mb-6 flex flex-wrap items-center justify-between gap-2"
        >
            <Button as-child variant="ghost" size="sm">
                <Link :href="show(orden.id)">
                    <ArrowLeft />
                    Volver a la orden
                </Link>
            </Button>
            <Button type="button" size="sm" @click="imprimir">
                <Printer />
                Imprimir
            </Button>
        </div>

        <header
            class="mb-4 flex flex-wrap items-start justify-between gap-4 border-b pb-3"
        >
            <div>
                <h1 class="text-lg font-semibold">
                    Orden de producción
                    <span class="font-mono">{{ orden.folio }}</span>
                </h1>
                <p class="text-sm">
                    {{ orden.producto
                    }}{{ orden.variante ? ` · ${orden.variante}` : '' }}
                    <span v-if="orden.sku" class="font-mono"
                        >({{ orden.sku }})</span
                    >
                </p>
            </div>
            <dl class="grid grid-cols-2 gap-x-6 gap-y-1 text-sm">
                <dt class="text-muted-foreground">Cantidad</dt>
                <dd class="tabular-nums">
                    {{ formatearCantidad(orden.cantidad_planeada) }}
                </dd>
                <dt class="text-muted-foreground">Prioridad</dt>
                <dd>{{ orden.prioridad_etiqueta }}</dd>
                <dt class="text-muted-foreground">Compromiso</dt>
                <dd>{{ orden.fecha_compromiso ?? '—' }}</dd>
                <dt class="text-muted-foreground">Máquina</dt>
                <dd>{{ orden.maquina?.nombre ?? '—' }}</dd>
                <dt class="text-muted-foreground">Receta</dt>
                <dd>
                    {{
                        orden.version_receta
                            ? `Versión ${orden.version_receta}`
                            : 'Sin planificar'
                    }}
                </dd>
                <dt class="text-muted-foreground">Pedido</dt>
                <dd>{{ orden.pedido?.folio ?? 'Stock' }}</dd>
            </dl>
        </header>

        <section class="mb-5">
            <h2 class="mb-2 text-sm font-semibold">Materiales</h2>
            <table class="tabla w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b text-left">
                        <th class="py-1 font-medium">Componente</th>
                        <th class="py-1 text-right font-medium">Estimado</th>
                        <th class="w-32 py-1 text-right font-medium">Real</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in consumos" :key="c.id" class="fila border-b">
                        <td class="py-1.5">
                            {{ c.articulo }}
                            <span class="text-muted-foreground"
                                >· {{ c.tipo_etiqueta }}</span
                            >
                        </td>
                        <td class="py-1.5 text-right tabular-nums">
                            {{ formatearCantidad(c.cantidad_estimada) }}
                            {{ c.unidad }}
                        </td>
                        <td class="casilla py-1.5 text-right">
                            {{
                                c.cantidad_real
                                    ? `${formatearCantidad(c.cantidad_real)} ${c.unidad}`
                                    : ''
                            }}
                        </td>
                    </tr>
                    <tr v-if="consumos.length === 0">
                        <td colspan="3" class="py-2 text-muted-foreground">
                            Planifica la orden para calcular los materiales.
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section class="mb-5">
            <h2 class="mb-2 text-sm font-semibold">Operaciones</h2>
            <table class="tabla w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b text-left">
                        <th class="py-1 font-medium">Operación</th>
                        <th class="py-1 text-right font-medium">Máquina</th>
                        <th class="py-1 text-right font-medium">
                            Mano de obra
                        </th>
                        <th class="w-40 py-1 text-right font-medium">
                            Inicio / fin
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="op in operaciones"
                        :key="op.id"
                        class="fila border-b"
                    >
                        <td class="py-1.5">
                            {{ op.nombre }}
                            <span class="text-muted-foreground"
                                >·
                                {{
                                    op.maquina ?? op.tipo_maquina ?? 'Manual'
                                }}</span
                            >
                        </td>
                        <td class="py-1.5 text-right tabular-nums">
                            {{ formatearHoras(op.horas_maquina) }}
                        </td>
                        <td class="py-1.5 text-right tabular-nums">
                            {{ formatearHoras(op.horas_mano_obra) }}
                        </td>
                        <td class="casilla py-1.5"></td>
                    </tr>
                    <tr v-if="operaciones.length === 0">
                        <td colspan="4" class="py-2 text-muted-foreground">
                            Sin operaciones registradas en la receta.
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section class="firmas grid grid-cols-3 gap-6 pt-8 text-sm">
            <div class="border-t pt-1">Piezas producidas</div>
            <div class="border-t pt-1">Piezas aprobadas</div>
            <div class="border-t pt-1">Firma de quien produjo</div>
        </section>

        <p v-if="orden.notas" class="mt-4 text-sm whitespace-pre-line">
            {{ orden.notas }}
        </p>
        <p class="mt-6 text-xs text-muted-foreground">
            Impresa el {{ impresa_en }}
        </p>
    </div>
</template>

<style scoped>
@media print {
    .no-imprimir {
        display: none !important;
    }

    .hoja {
        max-width: none;
        padding: 0;
        background: #fff;
        color: #000;
    }

    .tabla thead {
        display: table-header-group;
    }

    .fila,
    .firmas {
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .tabla tr,
    .firmas div {
        border-color: #000;
    }
}
</style>
