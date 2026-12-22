<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageHeader from '@/components/admin/PageHeader.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import {
    claseImporte,
    claseSeccion,
    claseTituloSeccion,
} from '@/components/finanzas/estados';
import SelectorRango from '@/components/finanzas/SelectorRango.vue';
import { show as cuentaShow } from '@/routes/admin/finanzas/cuentas';
import { index as documentosIndex } from '@/routes/admin/finanzas/documentos';
import { flujo, resultados } from '@/routes/admin/finanzas/reportes';
import { tablero } from '@/routes/admin/finanzas';
import type { Antiguedad, RangoDias } from '@/types/finanzas';

type Resumen = {
    ventas_netas: number;
    utilidad_bruta: number;
    utilidad_operativa: number;
    resultado_gerencial: number;
    gastos_operativos: number;
    cobros: number;
    flujo: {
        operacion: number;
        inversion: number;
        financiamiento: number;
        neto: number;
    };
    cuentas_por_cobrar: number;
    anticipos: number;
    cuentas_por_pagar: number;
    prestamos: number;
    inventario: number;
    margen_bruto_porcentaje?: string | null;
};

defineProps<{
    rango: RangoDias;
    resumen: Resumen;
    cuentas: {
        id: number;
        nombre: string;
        tipo: string;
        saldo_centavos: number;
    }[];
    antiguedad: { por_cobrar: Antiguedad; por_pagar: Antiguedad };
    leyenda: string;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Finanzas', href: tablero() }] },
});

const tramos: { clave: keyof Antiguedad; titulo: string }[] = [
    { clave: 'corriente', titulo: 'Al corriente' },
    { clave: 'd1_30', titulo: '1–30 días' },
    { clave: 'd31_60', titulo: '31–60 días' },
    { clave: 'd61_90', titulo: '61–90 días' },
    { clave: 'mas_90', titulo: 'Más de 90' },
    { clave: 'total', titulo: 'Total' },
];
</script>

<template>
    <Head title="Finanzas" />

    <div class="flex flex-1 flex-col">
        <PageHeader titulo="Finanzas" :descripcion="leyenda">
            <template #acciones>
                <SelectorRango :url="tablero.url()" :rango="rango" />
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <section :class="claseSeccion" aria-labelledby="seccion-resultado">
                <div
                    class="flex items-center justify-between border-b px-4 py-2.5"
                >
                    <h2
                        id="seccion-resultado"
                        class="text-compacto font-medium"
                    >
                        Resultado del periodo
                    </h2>
                    <Link
                        :href="resultados({ query: rango })"
                        class="text-xs text-muted-foreground hover:underline"
                        >Estado de resultados</Link
                    >
                </div>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-6"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Ventas netas
                        </dt>
                        <dd data-numerico>
                            {{ formatearCentavos(resumen.ventas_netas) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Utilidad bruta
                        </dt>
                        <dd
                            data-numerico
                            :class="claseImporte(resumen.utilidad_bruta)"
                        >
                            {{ formatearCentavos(resumen.utilidad_bruta) }}
                        </dd>
                    </div>
                    <div v-if="resumen.margen_bruto_porcentaje !== undefined">
                        <dt class="text-xs text-muted-foreground">
                            Margen bruto
                        </dt>
                        <dd data-numerico>
                            {{
                                resumen.margen_bruto_porcentaje === null
                                    ? '—'
                                    : `${resumen.margen_bruto_porcentaje} %`
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Gastos operativos
                        </dt>
                        <dd data-numerico>
                            {{ formatearCentavos(resumen.gastos_operativos) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Utilidad operativa
                        </dt>
                        <dd
                            data-numerico
                            :class="claseImporte(resumen.utilidad_operativa)"
                        >
                            {{ formatearCentavos(resumen.utilidad_operativa) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Resultado gerencial
                        </dt>
                        <dd
                            data-numerico
                            :class="claseImporte(resumen.resultado_gerencial)"
                        >
                            {{ formatearCentavos(resumen.resultado_gerencial) }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-flujo">
                <div
                    class="flex items-center justify-between border-b px-4 py-2.5"
                >
                    <h2 id="seccion-flujo" class="text-compacto font-medium">
                        Flujo de efectivo
                    </h2>
                    <Link
                        :href="flujo({ query: rango })"
                        class="text-xs text-muted-foreground hover:underline"
                        >Detalle de flujo</Link
                    >
                </div>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-5"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Cobros a clientes
                        </dt>
                        <dd data-numerico>
                            {{ formatearCentavos(resumen.cobros) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Operación</dt>
                        <dd
                            data-numerico
                            :class="claseImporte(resumen.flujo.operacion)"
                        >
                            {{ formatearCentavos(resumen.flujo.operacion) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Inversión</dt>
                        <dd
                            data-numerico
                            :class="claseImporte(resumen.flujo.inversion)"
                        >
                            {{ formatearCentavos(resumen.flujo.inversion) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Financiamiento
                        </dt>
                        <dd
                            data-numerico
                            :class="claseImporte(resumen.flujo.financiamiento)"
                        >
                            {{
                                formatearCentavos(resumen.flujo.financiamiento)
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Flujo neto
                        </dt>
                        <dd
                            data-numerico
                            class="font-medium"
                            :class="claseImporte(resumen.flujo.neto)"
                        >
                            {{ formatearCentavos(resumen.flujo.neto) }}
                        </dd>
                    </div>
                </dl>
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section :class="claseSeccion" aria-labelledby="seccion-saldos">
                    <h2 id="seccion-saldos" :class="claseTituloSeccion">
                        Saldos al cierre del rango
                    </h2>
                    <dl
                        class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3"
                    >
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Por cobrar
                            </dt>
                            <dd data-numerico>
                                {{
                                    formatearCentavos(
                                        resumen.cuentas_por_cobrar,
                                    )
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Anticipos de clientes
                            </dt>
                            <dd data-numerico>
                                {{ formatearCentavos(resumen.anticipos) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Por pagar
                            </dt>
                            <dd data-numerico>
                                {{
                                    formatearCentavos(resumen.cuentas_por_pagar)
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Préstamos
                            </dt>
                            <dd data-numerico>
                                {{ formatearCentavos(resumen.prestamos) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Inventario a costo
                            </dt>
                            <dd data-numerico>
                                {{ formatearCentavos(resumen.inventario) }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section
                    :class="claseSeccion"
                    aria-labelledby="seccion-cuentas"
                >
                    <h2 id="seccion-cuentas" :class="claseTituloSeccion">
                        Cuentas (saldo actual)
                    </h2>
                    <ul class="divide-y text-compacto">
                        <li
                            v-for="cuenta in cuentas"
                            :key="cuenta.id"
                            class="flex justify-between gap-2 px-4 py-2"
                        >
                            <Link
                                :href="cuentaShow(cuenta.id)"
                                class="hover:underline"
                                >{{ cuenta.nombre }}
                                <span class="text-xs text-muted-foreground"
                                    >· {{ cuenta.tipo }}</span
                                ></Link
                            >
                            <span
                                data-numerico
                                :class="claseImporte(cuenta.saldo_centavos)"
                                >{{
                                    formatearCentavos(cuenta.saldo_centavos)
                                }}</span
                            >
                        </li>
                        <li
                            v-if="cuentas.length === 0"
                            class="px-4 py-3 text-muted-foreground"
                        >
                            Sin cuentas activas.
                        </li>
                    </ul>
                </section>
            </div>

            <section :class="claseSeccion" aria-labelledby="seccion-antiguedad">
                <h2 id="seccion-antiguedad" :class="claseTituloSeccion">
                    Antigüedad de saldos (hoy)
                </h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-compacto">
                        <thead>
                            <tr class="border-b text-xs text-muted-foreground">
                                <th class="px-4 py-2 text-left font-medium" />
                                <th
                                    v-for="tramo in tramos"
                                    :key="tramo.clave"
                                    class="px-4 py-2 text-right font-medium"
                                >
                                    {{ tramo.titulo }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="border-b">
                                <th class="px-4 py-2 text-left font-normal">
                                    <Link
                                        :href="
                                            documentosIndex({
                                                query: {
                                                    naturaleza: 'por_cobrar',
                                                },
                                            })
                                        "
                                        class="hover:underline"
                                        >Por cobrar</Link
                                    >
                                </th>
                                <td
                                    v-for="tramo in tramos"
                                    :key="tramo.clave"
                                    class="px-4 py-2 text-right tabular-nums"
                                >
                                    {{
                                        formatearCentavos(
                                            antiguedad.por_cobrar[tramo.clave],
                                        )
                                    }}
                                </td>
                            </tr>
                            <tr>
                                <th class="px-4 py-2 text-left font-normal">
                                    <Link
                                        :href="
                                            documentosIndex({
                                                query: {
                                                    naturaleza: 'por_pagar',
                                                },
                                            })
                                        "
                                        class="hover:underline"
                                        >Por pagar</Link
                                    >
                                </th>
                                <td
                                    v-for="tramo in tramos"
                                    :key="tramo.clave"
                                    class="px-4 py-2 text-right tabular-nums"
                                >
                                    {{
                                        formatearCentavos(
                                            antiguedad.por_pagar[tramo.clave],
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</template>
