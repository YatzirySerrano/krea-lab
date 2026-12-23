<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { claseInput } from '@/components/finanzas/estados';
import { Input } from '@/components/ui/input';
import { reporte as rutaReporte } from '@/routes/admin/punto-venta';
import { show as sesionShow } from '@/routes/admin/punto-venta/sesiones';
import type { OpcionSelector } from '@/types';

type Importes = {
    tickets: number;
    vendido_centavos: number;
    cancelado_centavos: number;
    neto_centavos: number;
};

const props = defineProps<{
    reporte: {
        por_sesion: (Importes & {
            sesion_id: number;
            folio: string;
            caja: string;
            cajero: string;
        })[];
        por_cajero: (Importes & { usuario_id: number; cajero: string })[];
        por_metodo: {
            metodo: string;
            etiqueta: string;
            cobrado_centavos: number;
            reembolsado_centavos: number;
            neto_centavos: number;
        }[];
        totales: Importes;
    };
    filtros: {
        desde: string;
        hasta: string;
        caja_id: string;
        usuario_id: string;
    };
    cajas: OpcionSelector[];
    cajeros: OpcionSelector[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Reporte de mostrador', href: rutaReporte() }],
    },
});

const filtros = ref({ ...props.filtros });

watch(
    filtros,
    (valor) =>
        router.get(rutaReporte.url(), valor, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        }),
    { deep: true },
);
</script>

<template>
    <Head title="Reporte de mostrador" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Ventas de mostrador"
            descripcion="Reporte operativo con importes cobrados (impuestos incluidos) por día comercial. Ventas netas y utilidad están en los reportes financieros."
        />

        <div class="flex flex-wrap items-end gap-2 px-4 py-3 md:px-6">
            <label class="text-xs text-muted-foreground">
                Desde
                <Input
                    v-model="filtros.desde"
                    type="date"
                    :class="[claseInput, 'w-40']"
                />
            </label>
            <label class="text-xs text-muted-foreground">
                Hasta
                <Input
                    v-model="filtros.hasta"
                    type="date"
                    :class="[claseInput, 'w-40']"
                />
            </label>
            <SelectorFiltro
                v-model="filtros.caja_id"
                :opciones="cajas"
                etiqueta="Caja"
                texto-todos="Todas las cajas"
            />
            <SelectorFiltro
                v-model="filtros.usuario_id"
                :opciones="cajeros"
                etiqueta="Cajero"
                texto-todos="Todos los cajeros"
            />
        </div>

        <div class="grid gap-4 px-4 pb-6 text-compacto md:px-6 xl:grid-cols-2">
            <dl
                class="grid grid-cols-2 gap-px overflow-hidden rounded-md border bg-border sm:grid-cols-4 xl:col-span-2"
            >
                <div class="bg-background p-3">
                    <dt class="text-xs text-muted-foreground">Tickets</dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        {{ reporte.totales.tickets }}
                    </dd>
                </div>
                <div class="bg-background p-3">
                    <dt class="text-xs text-muted-foreground">Vendido</dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        {{
                            formatearCentavos(reporte.totales.vendido_centavos)
                        }}
                    </dd>
                </div>
                <div class="bg-background p-3">
                    <dt class="text-xs text-muted-foreground">Cancelado</dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        {{
                            formatearCentavos(
                                reporte.totales.cancelado_centavos,
                            )
                        }}
                    </dd>
                </div>
                <div class="bg-background p-3">
                    <dt class="text-xs text-muted-foreground">Neto</dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        {{ formatearCentavos(reporte.totales.neto_centavos) }}
                    </dd>
                </div>
            </dl>

            <table class="w-full rounded-md border xl:col-span-2">
                <caption
                    class="px-3 pt-2 text-left text-xs font-medium text-muted-foreground"
                >
                    Por sesión
                </caption>
                <thead class="text-xs text-muted-foreground">
                    <tr>
                        <th class="px-3 py-1 text-left font-normal">Sesión</th>
                        <th class="px-3 py-1 text-left font-normal">Caja</th>
                        <th class="px-3 py-1 text-left font-normal">Cajero</th>
                        <th class="px-3 py-1 text-right font-normal">
                            Tickets
                        </th>
                        <th class="px-3 py-1 text-right font-normal">
                            Vendido
                        </th>
                        <th class="px-3 py-1 text-right font-normal">
                            Cancelado
                        </th>
                        <th class="px-3 py-1 text-right font-normal">Neto</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="reporte.por_sesion.length === 0">
                        <td
                            colspan="7"
                            class="px-3 py-4 text-center text-muted-foreground"
                        >
                            Sin ventas en el rango.
                        </td>
                    </tr>
                    <tr
                        v-for="f in reporte.por_sesion"
                        :key="f.sesion_id"
                        class="border-t"
                    >
                        <td class="px-3 py-1">
                            <Link
                                :href="sesionShow(f.sesion_id)"
                                class="font-mono underline-offset-2 hover:underline"
                                >{{ f.folio }}</Link
                            >
                        </td>
                        <td class="px-3 py-1">{{ f.caja }}</td>
                        <td class="px-3 py-1">{{ f.cajero }}</td>
                        <td class="px-3 py-1 text-right tabular-nums">
                            {{ f.tickets }}
                        </td>
                        <td class="px-3 py-1 text-right tabular-nums">
                            {{ formatearCentavos(f.vendido_centavos) }}
                        </td>
                        <td class="px-3 py-1 text-right tabular-nums">
                            {{ formatearCentavos(f.cancelado_centavos) }}
                        </td>
                        <td class="px-3 py-1 text-right tabular-nums">
                            {{ formatearCentavos(f.neto_centavos) }}
                        </td>
                    </tr>
                </tbody>
            </table>

            <table class="w-full rounded-md border">
                <caption
                    class="px-3 pt-2 text-left text-xs font-medium text-muted-foreground"
                >
                    Por cajero
                </caption>
                <thead class="text-xs text-muted-foreground">
                    <tr>
                        <th class="px-3 py-1 text-left font-normal">Cajero</th>
                        <th class="px-3 py-1 text-right font-normal">
                            Tickets
                        </th>
                        <th class="px-3 py-1 text-right font-normal">
                            Vendido
                        </th>
                        <th class="px-3 py-1 text-right font-normal">Neto</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="f in reporte.por_cajero"
                        :key="f.usuario_id"
                        class="border-t"
                    >
                        <td class="px-3 py-1">{{ f.cajero }}</td>
                        <td class="px-3 py-1 text-right tabular-nums">
                            {{ f.tickets }}
                        </td>
                        <td class="px-3 py-1 text-right tabular-nums">
                            {{ formatearCentavos(f.vendido_centavos) }}
                        </td>
                        <td class="px-3 py-1 text-right tabular-nums">
                            {{ formatearCentavos(f.neto_centavos) }}
                        </td>
                    </tr>
                </tbody>
            </table>

            <table class="w-full rounded-md border">
                <caption
                    class="px-3 pt-2 text-left text-xs font-medium text-muted-foreground"
                >
                    Por forma de pago
                </caption>
                <thead class="text-xs text-muted-foreground">
                    <tr>
                        <th class="px-3 py-1 text-left font-normal">Método</th>
                        <th class="px-3 py-1 text-right font-normal">
                            Cobrado
                        </th>
                        <th class="px-3 py-1 text-right font-normal">
                            Reembolsado
                        </th>
                        <th class="px-3 py-1 text-right font-normal">Neto</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="f in reporte.por_metodo"
                        :key="f.metodo"
                        class="border-t"
                    >
                        <td class="px-3 py-1">{{ f.etiqueta }}</td>
                        <td class="px-3 py-1 text-right tabular-nums">
                            {{ formatearCentavos(f.cobrado_centavos) }}
                        </td>
                        <td class="px-3 py-1 text-right tabular-nums">
                            {{ formatearCentavos(f.reembolsado_centavos) }}
                        </td>
                        <td class="px-3 py-1 text-right tabular-nums">
                            {{ formatearCentavos(f.neto_centavos) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
