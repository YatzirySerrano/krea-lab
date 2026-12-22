<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { claseImporte, claseSeccion } from '@/components/finanzas/estados';
import SelectorRango from '@/components/finanzas/SelectorRango.vue';
import { tablero } from '@/routes/admin/finanzas';
import { flujo as rutaFlujo } from '@/routes/admin/finanzas/reportes';
import type { OpcionSelector } from '@/types';
import type { RangoDias } from '@/types/finanzas';

const props = defineProps<{
    rango: RangoDias;
    cuenta: string;
    cuentas: OpcionSelector[];
    flujo: {
        operacion: number;
        inversion: number;
        financiamiento: number;
        ninguna: number;
        neto: number;
    };
    cobros: number;
    conciliacion: {
        utilidad_operativa: number;
        flujo_operacion_calculado: number;
    } | null;
    leyenda: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Finanzas', href: tablero() },
            { title: 'Flujo de efectivo', href: rutaFlujo() },
        ],
    },
});

const cuentaElegida = ref(props.cuenta);
</script>

<template>
    <Head title="Flujo de efectivo" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Flujo de efectivo"
            descripcion="Dinero que entró y salió de las cuentas, por actividad. Base de efectivo."
        >
            <template #acciones>
                <SelectorRango
                    :url="rutaFlujo.url()"
                    :rango="rango"
                    :extra="
                        cuentaElegida === '' ? {} : { cuenta: cuentaElegida }
                    "
                >
                    <label
                        class="flex flex-col gap-1 text-xs text-muted-foreground"
                    >
                        Cuenta
                        <SelectorFiltro
                            v-model="cuentaElegida"
                            :opciones="cuentas"
                            etiqueta="Cuenta"
                            texto-todos="Consolidado"
                        />
                    </label>
                </SelectorRango>
            </template>
        </PageHeader>

        <div class="flex max-w-3xl flex-col gap-4 px-4 py-6 md:px-6">
            <Aviso tono="info">{{ leyenda }}</Aviso>
            <section :class="claseSeccion" aria-label="Flujo de efectivo">
                <table class="w-full text-compacto">
                    <caption
                        class="border-b px-4 py-2.5 text-left text-xs text-muted-foreground"
                    >
                        Del
                        {{ rango.desde }}
                        al
                        {{ rango.hasta
                        }}.
                        {{
                            cuenta === ''
                                ? 'Consolidado: las transferencias entre cuentas propias se excluyen.'
                                : 'Una cuenta: las transferencias sí cuentan.'
                        }}
                    </caption>
                    <tbody>
                        <tr>
                            <th class="px-4 py-1.5 text-left font-normal">
                                Actividades de operación
                            </th>
                            <td
                                class="px-4 py-1.5 text-right tabular-nums"
                                :class="claseImporte(flujo.operacion)"
                            >
                                {{ formatearCentavos(flujo.operacion) }}
                            </td>
                        </tr>
                        <tr>
                            <th
                                class="px-4 py-1.5 pl-8 text-left font-normal text-muted-foreground"
                            >
                                De ellas, cobros netos a clientes
                            </th>
                            <td
                                class="px-4 py-1.5 text-right text-muted-foreground tabular-nums"
                            >
                                {{ formatearCentavos(cobros) }}
                            </td>
                        </tr>
                        <tr>
                            <th class="px-4 py-1.5 text-left font-normal">
                                Actividades de inversión
                            </th>
                            <td
                                class="px-4 py-1.5 text-right tabular-nums"
                                :class="claseImporte(flujo.inversion)"
                            >
                                {{ formatearCentavos(flujo.inversion) }}
                            </td>
                        </tr>
                        <tr>
                            <th class="px-4 py-1.5 text-left font-normal">
                                Actividades de financiamiento
                            </th>
                            <td
                                class="px-4 py-1.5 text-right tabular-nums"
                                :class="claseImporte(flujo.financiamiento)"
                            >
                                {{ formatearCentavos(flujo.financiamiento) }}
                            </td>
                        </tr>
                        <tr v-if="flujo.ninguna !== 0">
                            <th class="px-4 py-1.5 text-left font-normal">
                                Transferencias entre cuentas
                            </th>
                            <td
                                class="px-4 py-1.5 text-right tabular-nums"
                                :class="claseImporte(flujo.ninguna)"
                            >
                                {{ formatearCentavos(flujo.ninguna) }}
                            </td>
                        </tr>
                        <tr class="border-t text-base font-semibold">
                            <th class="px-4 py-2 text-left">Flujo neto</th>
                            <td
                                class="px-4 py-2 text-right tabular-nums"
                                :class="claseImporte(flujo.neto)"
                            >
                                {{ formatearCentavos(flujo.neto) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <section
                v-if="conciliacion"
                :class="claseSeccion"
                aria-label="Conciliación"
            >
                <table class="w-full text-compacto">
                    <caption
                        class="border-b px-4 py-2.5 text-left text-xs text-muted-foreground"
                    >
                        Conciliación: utilidad operativa ajustada por cambios en
                        por cobrar, anticipos, inventario, por pagar e
                        impuestos.
                    </caption>
                    <tbody>
                        <tr>
                            <th class="px-4 py-1.5 text-left font-normal">
                                Utilidad operativa
                            </th>
                            <td class="px-4 py-1.5 text-right tabular-nums">
                                {{
                                    formatearCentavos(
                                        conciliacion.utilidad_operativa,
                                    )
                                }}
                            </td>
                        </tr>
                        <tr>
                            <th class="px-4 py-1.5 text-left font-normal">
                                Flujo de operación conciliado
                            </th>
                            <td class="px-4 py-1.5 text-right tabular-nums">
                                {{
                                    formatearCentavos(
                                        conciliacion.flujo_operacion_calculado,
                                    )
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>
    </div>
</template>
