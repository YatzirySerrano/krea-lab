<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { claseImporte, claseSeccion } from '@/components/finanzas/estados';
import SelectorRango from '@/components/finanzas/SelectorRango.vue';
import { tablero } from '@/routes/admin/finanzas';
import { resultados as rutaResultados } from '@/routes/admin/finanzas/reportes';
import type { RangoDias } from '@/types/finanzas';

type Resultados = {
    ventas_brutas: number;
    descuentos: number;
    devoluciones: number;
    ventas_netas: number;
    ingresos_envio: number;
    costo_ventas: number;
    utilidad_bruta: number;
    gastos_operativos: number;
    gastos_operativos_detalle: Record<string, number>;
    utilidad_operativa: number;
    gastos_financieros: number;
    resultado_financiero: number;
    resultado_gerencial: number;
    margen_bruto_porcentaje?: string | null;
};

const props = defineProps<{
    rango: RangoDias;
    resultados: Resultados;
    categorias: Record<string, string>;
    leyenda: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Finanzas', href: tablero() },
            { title: 'Estado de resultados', href: rutaResultados() },
        ],
    },
});

const etiquetasEspeciales: Record<string, string> = {
    mermas: 'Mermas de inventario',
    depreciacion: 'Depreciación',
};

const detalleGastos = computed(() =>
    Object.entries(props.resultados.gastos_operativos_detalle).map(
        ([clave, monto]) => ({
            clave,
            titulo:
                etiquetasEspeciales[clave] ?? props.categorias[clave] ?? clave,
            monto,
        }),
    ),
);

type Renglon = {
    titulo: string;
    monto: number;
    nivel: 'detalle' | 'subtotal' | 'total';
    restar?: boolean;
};

const renglones = computed<Renglon[]>(() => [
    {
        titulo: 'Ventas brutas',
        monto: props.resultados.ventas_brutas,
        nivel: 'detalle',
    },
    {
        titulo: 'Descuentos',
        monto: props.resultados.descuentos,
        nivel: 'detalle',
        restar: true,
    },
    {
        titulo: 'Devoluciones y bonificaciones',
        monto: props.resultados.devoluciones,
        nivel: 'detalle',
        restar: true,
    },
    {
        titulo: 'Ventas netas',
        monto: props.resultados.ventas_netas,
        nivel: 'subtotal',
    },
    {
        titulo: 'Costo de ventas',
        monto: props.resultados.costo_ventas,
        nivel: 'detalle',
        restar: true,
    },
    {
        titulo: 'Utilidad bruta',
        monto: props.resultados.utilidad_bruta,
        nivel: 'subtotal',
    },
]);
</script>

<template>
    <Head title="Estado de resultados" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Estado de resultados"
            descripcion="Gerencial, sobre ventas reconocidas (base devengada), sin impuestos trasladados."
        >
            <template #acciones>
                <SelectorRango :url="rutaResultados.url()" :rango="rango" />
            </template>
        </PageHeader>

        <div class="flex max-w-3xl flex-col gap-4 px-4 py-6 md:px-6">
            <Aviso tono="info">{{ leyenda }}</Aviso>

            <section :class="claseSeccion" aria-label="Estado de resultados">
                <table class="w-full text-compacto">
                    <caption
                        class="border-b px-4 py-2.5 text-left text-xs text-muted-foreground"
                    >
                        Del
                        {{ rango.desde }}
                        al
                        {{ rango.hasta }}
                        (días comerciales, hora de la Ciudad de México)
                    </caption>
                    <tbody>
                        <tr
                            v-for="renglon in renglones"
                            :key="renglon.titulo"
                            :class="
                                renglon.nivel === 'subtotal'
                                    ? 'border-t font-medium'
                                    : ''
                            "
                        >
                            <th
                                class="px-4 py-1.5 text-left font-[inherit]"
                                :class="
                                    renglon.nivel === 'detalle' ? 'pl-8' : ''
                                "
                            >
                                {{ renglon.titulo }}
                            </th>
                            <td
                                class="px-4 py-1.5 text-right tabular-nums"
                                :class="claseImporte(renglon.monto)"
                            >
                                {{
                                    renglon.restar && renglon.monto !== 0
                                        ? '−'
                                        : ''
                                }}{{ formatearCentavos(renglon.monto) }}
                            </td>
                        </tr>
                        <tr
                            v-if="
                                resultados.margen_bruto_porcentaje !== undefined
                            "
                        >
                            <th
                                class="px-4 py-1.5 pl-8 text-left font-normal text-muted-foreground"
                            >
                                Margen bruto
                            </th>
                            <td
                                class="px-4 py-1.5 text-right text-muted-foreground tabular-nums"
                            >
                                {{
                                    resultados.margen_bruto_porcentaje === null
                                        ? '—'
                                        : `${resultados.margen_bruto_porcentaje} %`
                                }}
                            </td>
                        </tr>
                        <tr v-for="gasto in detalleGastos" :key="gasto.clave">
                            <th class="px-4 py-1.5 pl-8 text-left font-normal">
                                {{ gasto.titulo }}
                            </th>
                            <td class="px-4 py-1.5 text-right tabular-nums">
                                {{ gasto.monto !== 0 ? '−' : ''
                                }}{{ formatearCentavos(gasto.monto) }}
                            </td>
                        </tr>
                        <tr class="font-medium">
                            <th class="px-4 py-1.5 pl-8 text-left">
                                Gastos operativos
                            </th>
                            <td class="px-4 py-1.5 text-right tabular-nums">
                                {{
                                    resultados.gastos_operativos !== 0
                                        ? '−'
                                        : ''
                                }}{{
                                    formatearCentavos(
                                        resultados.gastos_operativos,
                                    )
                                }}
                            </td>
                        </tr>
                        <tr class="border-t font-medium">
                            <th class="px-4 py-1.5 text-left">
                                Utilidad operativa
                            </th>
                            <td
                                class="px-4 py-1.5 text-right tabular-nums"
                                :class="
                                    claseImporte(resultados.utilidad_operativa)
                                "
                            >
                                {{
                                    formatearCentavos(
                                        resultados.utilidad_operativa,
                                    )
                                }}
                            </td>
                        </tr>
                        <tr>
                            <th class="px-4 py-1.5 pl-8 text-left font-normal">
                                Gastos financieros (intereses y comisiones)
                            </th>
                            <td class="px-4 py-1.5 text-right tabular-nums">
                                {{
                                    resultados.gastos_financieros !== 0
                                        ? '−'
                                        : ''
                                }}{{
                                    formatearCentavos(
                                        resultados.gastos_financieros,
                                    )
                                }}
                            </td>
                        </tr>
                        <tr>
                            <th class="px-4 py-1.5 pl-8 text-left font-normal">
                                Resultado financiero
                            </th>
                            <td
                                class="px-4 py-1.5 text-right tabular-nums"
                                :class="
                                    claseImporte(
                                        resultados.resultado_financiero,
                                    )
                                "
                            >
                                {{
                                    formatearCentavos(
                                        resultados.resultado_financiero,
                                    )
                                }}
                            </td>
                        </tr>
                        <tr class="border-t text-base font-semibold">
                            <th class="px-4 py-2 text-left">
                                Resultado gerencial
                            </th>
                            <td
                                class="px-4 py-2 text-right tabular-nums"
                                :class="
                                    claseImporte(resultados.resultado_gerencial)
                                "
                            >
                                {{
                                    formatearCentavos(
                                        resultados.resultado_gerencial,
                                    )
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p class="border-t px-4 py-2 text-xs text-muted-foreground">
                    Ingresos por envío incluidos en ventas:
                    {{ formatearCentavos(resultados.ingresos_envio) }}. No es
                    contabilidad fiscal.
                </p>
            </section>
        </div>
    </div>
</template>
