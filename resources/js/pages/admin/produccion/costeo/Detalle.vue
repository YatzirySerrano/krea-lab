<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import {
    formatearCantidad,
    formatearCentavos,
    formatearCostoUnitario,
} from '@/components/inventario/formato';
import {
    claseEncabezadoSeccion,
    claseInput,
    claseSeccion,
    claseSelect,
    formatearHoras,
    formatearPorcentaje,
} from '@/components/maquinaria/presentacion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index, show } from '@/routes/admin/produccion/costeo';
import { show as detalleReceta } from '@/routes/admin/produccion/recetas';
import { index as tarifas } from '@/routes/admin/produccion/tarifas';
import { show as editorVersion } from '@/routes/admin/produccion/versiones';
import type { BreadcrumbItem, ColumnaTabla, OpcionSelector } from '@/types';
import type {
    ResultadoCosto,
    TotalesCosto,
    VarianteConMargen,
} from '@/types/produccion';

const props = defineProps<{
    receta: {
        id: number;
        nombre: string;
        producto: string;
        variante: string | null;
    };
    versiones: OpcionSelector[];
    versionSeleccionada: { id: number; numero: number; estado: string } | null;
    parametros: {
        cantidad: string;
        margen_objetivo: string;
        markup_objetivo: string;
    };
    resultado: ResultadoCosto | null;
    calculadoEn: string;
    variantes: VarianteConMargen[];
    sugerido: {
        desde_margen: number | null;
        desde_markup: number | null;
        multiplo_centavos: number;
    } | null;
    puedeEditarTarifas: boolean;
    puedeEditarPrecios: boolean;
}>();

defineOptions({
    layout: (paginaProps: { receta: { id: number; nombre: string } }) => ({
        breadcrumbs: [
            { title: 'Costeo', href: index() },
            {
                title: paginaProps.receta.nombre,
                href: show(paginaProps.receta.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

const consulta = reactive({
    version: props.versionSeleccionada
        ? String(props.versionSeleccionada.id)
        : '',
    cantidad: props.parametros.cantidad,
    margen_objetivo: props.parametros.margen_objetivo,
    markup_objetivo: props.parametros.markup_objetivo,
});

const calculando = ref(false);

function recalcular(): void {
    const query: Record<string, string> = {};

    for (const [clave, valor] of Object.entries(consulta)) {
        if (valor.trim() !== '') {
            query[clave] = valor.trim();
        }
    }

    router.get(show.url(props.receta.id), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => (calculando.value = true),
        onFinish: () => (calculando.value = false),
    });
}

const conceptos: { clave: keyof TotalesCosto; etiqueta: string }[] = [
    { clave: 'materiales', etiqueta: 'Materiales' },
    { clave: 'insumos', etiqueta: 'Insumos' },
    { clave: 'empaque', etiqueta: 'Empaque' },
    { clave: 'maquina', etiqueta: 'Máquina' },
    { clave: 'mano_obra', etiqueta: 'Mano de obra' },
    { clave: 'indirectos', etiqueta: 'Indirectos' },
    { clave: 'otros', etiqueta: 'Otros' },
];

const columnasComponentes: ColumnaTabla[] = [
    { clave: 'descripcion', titulo: 'Componente' },
    { clave: 'consumo', titulo: 'Consumo', alineacion: 'derecha' },
    {
        clave: 'merma_porcentaje',
        titulo: 'Merma',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'costo_centavos_por_unidad',
        titulo: 'Costo promedio',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'importe', titulo: 'Importe', alineacion: 'derecha' },
];

const columnasOperaciones: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Operación' },
    {
        clave: 'lotes',
        titulo: 'Lotes',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'horas_maquina', titulo: 'Máquina', alineacion: 'derecha' },
    {
        clave: 'tarifa',
        titulo: 'Tarifa por hora',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'importe_maquina',
        titulo: 'Importe máquina',
        alineacion: 'derecha',
    },
    {
        clave: 'horas_mano_obra',
        titulo: 'Mano de obra',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'importe_mano_obra',
        titulo: 'Importe mano de obra',
        alineacion: 'derecha',
    },
];

const columnasVariantes: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Variante' },
    { clave: 'precio_centavos', titulo: 'Precio', alineacion: 'derecha' },
    {
        clave: 'precio_neto_centavos',
        titulo: 'Precio sin impuestos',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'comision_estimada_centavos',
        titulo: 'Comisión estimada',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'margen', titulo: 'Margen', alineacion: 'derecha' },
    {
        clave: 'markup',
        titulo: 'Markup',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'margen_despues_comision',
        titulo: 'Margen tras comisión',
        alineacion: 'derecha',
    },
];

function claseMargen(valor: string | null): string | undefined {
    return valor !== null && Number(valor) < 0 ? 'text-destructive' : undefined;
}
</script>

<template>
    <Head :title="`Costo · ${receta.nombre}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="`Costo estándar · ${receta.nombre}`"
            :descripcion="`${receta.producto} · ${receta.variante ?? 'Todas las variantes'}. Estimación con tarifas vigentes y costo promedio de inventario; no es contabilidad fiscal.`"
        >
            <template #acciones>
                <Button as-child size="sm" variant="outline">
                    <Link :href="detalleReceta(receta.id)">Ver receta</Link>
                </Button>
                <Button
                    v-if="puedeEditarTarifas"
                    as-child
                    size="sm"
                    variant="outline"
                >
                    <Link :href="tarifas()">Tarifas</Link>
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <form
                :class="claseSeccion"
                aria-labelledby="seccion-parametros"
                novalidate
                @submit.prevent="recalcular"
            >
                <h2
                    id="seccion-parametros"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Parámetros
                </h2>
                <div
                    class="grid items-end gap-4 p-4 sm:grid-cols-2 lg:grid-cols-5"
                >
                    <CampoFormulario v-slot="{ id }" etiqueta="Versión">
                        <select
                            :id="id"
                            v-model="consulta.version"
                            :class="claseSelect"
                        >
                            <option
                                v-for="opcion in versiones"
                                :key="opcion.valor"
                                :value="opcion.valor"
                            >
                                {{ opcion.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Cantidad a producir"
                    >
                        <Input
                            :id="id"
                            v-model="consulta.cantidad"
                            :class="claseInput"
                            inputmode="decimal"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Margen objetivo (%)"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="consulta.margen_objetivo"
                            :class="claseInput"
                            inputmode="decimal"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Markup objetivo (%)"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="consulta.markup_objetivo"
                            :class="claseInput"
                            inputmode="decimal"
                        />
                    </CampoFormulario>
                    <div class="flex justify-end">
                        <Button type="submit" size="sm" :disabled="calculando">
                            Recalcular
                        </Button>
                    </div>
                </div>
            </form>

            <EstadoVacio
                v-if="!resultado"
                titulo="Sin versión para costear"
                descripcion="Crea una versión de la receta con componentes u operaciones."
            />

            <template v-else>
                <Aviso
                    v-if="!resultado.completo"
                    tono="advertencia"
                    titulo="Faltan datos para calcular el costo"
                >
                    <ul class="list-disc space-y-0.5 pl-4">
                        <li
                            v-for="faltante in resultado.faltantes"
                            :key="faltante"
                        >
                            {{ faltante }}
                        </li>
                    </ul>
                    <p v-if="puedeEditarTarifas" class="mt-2">
                        <Link :href="tarifas()" class="font-medium underline"
                            >Revisar tarifas de costeo</Link
                        >
                    </p>
                </Aviso>

                <section
                    v-if="resultado.totales"
                    :class="claseSeccion"
                    aria-labelledby="seccion-totales"
                >
                    <div :class="claseEncabezadoSeccion">
                        <h2
                            id="seccion-totales"
                            class="text-compacto font-medium"
                        >
                            Costo para
                            {{ formatearCantidad(resultado.cantidad) }}
                            {{
                                Number(resultado.cantidad) === 1
                                    ? 'unidad'
                                    : 'unidades'
                            }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Calculado {{ calculadoEn }}
                            <template v-if="versionSeleccionada">
                                ·
                                <Link
                                    :href="
                                        editorVersion(versionSeleccionada.id)
                                    "
                                    class="hover:underline"
                                    >versión
                                    {{ versionSeleccionada.numero }}</Link
                                >
                            </template>
                        </p>
                    </div>
                    <div class="grid gap-6 p-4 md:grid-cols-[1fr_auto]">
                        <dl
                            class="grid grid-cols-2 gap-x-6 gap-y-1.5 text-compacto sm:grid-cols-4"
                        >
                            <div
                                v-for="concepto in conceptos"
                                :key="concepto.clave"
                            >
                                <dt class="text-xs text-muted-foreground">
                                    {{ concepto.etiqueta }}
                                </dt>
                                <dd class="tabular-nums">
                                    {{
                                        formatearCentavos(
                                            resultado.totales[concepto.clave],
                                        )
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Merma incluida
                                </dt>
                                <dd class="tabular-nums">
                                    {{
                                        formatearCostoUnitario(
                                            resultado.merma_incluida_centavos,
                                        )
                                    }}
                                </dd>
                            </div>
                        </dl>
                        <dl
                            class="flex flex-col gap-1.5 border-t pt-4 text-compacto md:min-w-56 md:border-t-0 md:border-l md:pt-0 md:pl-6"
                        >
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted-foreground">Total</dt>
                                <dd
                                    class="font-medium tabular-nums"
                                    data-test="costo-total"
                                >
                                    {{
                                        formatearCentavos(
                                            resultado.totales.total,
                                        )
                                    }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted-foreground">
                                    Por unidad
                                </dt>
                                <dd
                                    class="text-base font-semibold tabular-nums"
                                >
                                    {{
                                        formatearCostoUnitario(
                                            resultado.costo_unitario_centavos,
                                        )
                                    }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-4 text-xs">
                                <dt class="text-muted-foreground">
                                    Capitalizable
                                </dt>
                                <dd class="tabular-nums">
                                    {{
                                        formatearCentavos(
                                            resultado.totales.capitalizable,
                                        )
                                    }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-4 text-xs">
                                <dt class="text-muted-foreground">
                                    No capitalizable
                                </dt>
                                <dd class="tabular-nums">
                                    {{
                                        formatearCentavos(
                                            resultado.totales.no_capitalizable,
                                        )
                                    }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </section>

                <section
                    :class="claseSeccion"
                    aria-labelledby="seccion-componentes"
                >
                    <h2
                        id="seccion-componentes"
                        class="border-b px-4 py-2.5 text-compacto font-medium"
                    >
                        Componentes
                    </h2>
                    <DataTable
                        :columnas="columnasComponentes"
                        :filas="resultado.componentes"
                        :clave-fila="(fila) => fila.componente_receta_id"
                        etiqueta="Costo de componentes"
                        titulo-vacio="Sin componentes"
                    >
                        <template #celda-descripcion="{ fila }">
                            <div class="min-w-0">
                                <span class="block font-medium">{{
                                    fila.descripcion
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{
                                        formatearCantidad(
                                            fila.cantidad_por_unidad,
                                        )
                                    }}
                                    {{ fila.unidad }} por unidad</span
                                >
                            </div>
                        </template>
                        <template #celda-consumo="{ fila }">
                            <span class="tabular-nums"
                                >{{ formatearCantidad(fila.consumo) }}
                                {{ fila.unidad_articulo }}</span
                            >
                        </template>
                        <template #celda-merma_porcentaje="{ fila }">
                            <span class="tabular-nums">{{
                                formatearPorcentaje(fila.merma_porcentaje)
                            }}</span>
                        </template>
                        <template #celda-costo_centavos_por_unidad="{ fila }">
                            <span class="tabular-nums"
                                >{{
                                    formatearCostoUnitario(
                                        fila.costo_centavos_por_unidad,
                                    )
                                }}
                                / {{ fila.unidad_articulo }}</span
                            >
                        </template>
                        <template #celda-importe="{ fila }">
                            <span class="tabular-nums">{{
                                formatearCostoUnitario(fila.importe)
                            }}</span>
                        </template>
                    </DataTable>
                </section>

                <section
                    :class="claseSeccion"
                    aria-labelledby="seccion-operaciones"
                >
                    <h2
                        id="seccion-operaciones"
                        class="border-b px-4 py-2.5 text-compacto font-medium"
                    >
                        Operaciones
                    </h2>
                    <DataTable
                        :columnas="columnasOperaciones"
                        :filas="resultado.operaciones"
                        :clave-fila="(fila) => fila.operacion_receta_id"
                        etiqueta="Costo de operaciones"
                        titulo-vacio="Sin operaciones"
                    >
                        <template #celda-nombre="{ fila }">
                            <div class="min-w-0">
                                <span class="block font-medium"
                                    >{{ fila.secuencia }} ·
                                    {{ fila.nombre }}</span
                                >
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{
                                        fila.maquina ??
                                        fila.tipo_maquina ??
                                        'Manual'
                                    }}</span
                                >
                            </div>
                        </template>
                        <template #celda-lotes="{ fila }">
                            <span class="tabular-nums">{{
                                formatearCantidad(fila.lotes)
                            }}</span>
                        </template>
                        <template #celda-horas_maquina="{ fila }">
                            <span class="tabular-nums">{{
                                formatearHoras(fila.horas_maquina)
                            }}</span>
                        </template>
                        <template #celda-tarifa="{ fila }">
                            <span
                                v-if="fila.tarifa_maquina_centavos_por_hora"
                                class="tabular-nums"
                                :title="`Depreciación ${formatearCostoUnitario(fila.tarifa_maquina_centavos_por_hora.depreciacion)} · energía ${formatearCostoUnitario(fila.tarifa_maquina_centavos_por_hora.energia)} · operativo ${formatearCostoUnitario(fila.tarifa_maquina_centavos_por_hora.operativo)}`"
                                >{{
                                    formatearCostoUnitario(
                                        fila.tarifa_maquina_centavos_por_hora
                                            .total,
                                    )
                                }}</span
                            >
                            <span v-else class="text-muted-foreground">—</span>
                        </template>
                        <template #celda-importe_maquina="{ fila }">
                            <span class="tabular-nums">{{
                                formatearCostoUnitario(fila.importe_maquina)
                            }}</span>
                        </template>
                        <template #celda-horas_mano_obra="{ fila }">
                            <span class="tabular-nums">{{
                                formatearHoras(fila.horas_mano_obra)
                            }}</span>
                        </template>
                        <template #celda-importe_mano_obra="{ fila }">
                            <span class="tabular-nums">{{
                                formatearCostoUnitario(fila.importe_mano_obra)
                            }}</span>
                        </template>
                    </DataTable>
                </section>

                <section
                    :class="claseSeccion"
                    aria-labelledby="seccion-precios"
                >
                    <div :class="claseEncabezadoSeccion">
                        <h2
                            id="seccion-precios"
                            class="text-compacto font-medium"
                        >
                            Precio y margen por variante
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Margen sobre el precio sin impuestos. Los precios se
                            cambian en el catálogo.
                        </p>
                    </div>
                    <div
                        v-if="
                            sugerido &&
                            (sugerido.desde_margen !== null ||
                                sugerido.desde_markup !== null)
                        "
                        class="flex flex-wrap gap-x-8 gap-y-1 border-b px-4 py-2.5 text-compacto"
                    >
                        <p v-if="sugerido.desde_margen !== null">
                            <span class="text-muted-foreground"
                                >Precio sin impuestos para
                                {{
                                    formatearPorcentaje(
                                        parametros.margen_objetivo,
                                    )
                                }}
                                de margen:</span
                            >
                            <span
                                class="ml-1 font-medium tabular-nums"
                                data-test="sugerido-margen"
                                >{{
                                    formatearCentavos(sugerido.desde_margen)
                                }}</span
                            >
                        </p>
                        <p v-if="sugerido.desde_markup !== null">
                            <span class="text-muted-foreground"
                                >Precio sin impuestos para
                                {{
                                    formatearPorcentaje(
                                        parametros.markup_objetivo,
                                    )
                                }}
                                de markup:</span
                            >
                            <span class="ml-1 font-medium tabular-nums">{{
                                formatearCentavos(sugerido.desde_markup)
                            }}</span>
                        </p>
                        <p
                            v-if="sugerido.multiplo_centavos > 1"
                            class="text-xs text-muted-foreground"
                        >
                            Redondeado hacia arriba a múltiplos de
                            {{ formatearCentavos(sugerido.multiplo_centavos) }}.
                        </p>
                    </div>
                    <DataTable
                        :columnas="columnasVariantes"
                        :filas="variantes"
                        etiqueta="Margen por variante"
                        titulo-vacio="Sin variantes"
                    >
                        <template #celda-nombre="{ fila }">
                            <div class="min-w-0">
                                <span class="block font-medium">{{
                                    fila.nombre
                                }}</span>
                                <span
                                    class="block font-mono text-xs text-muted-foreground"
                                    >{{ fila.sku }}</span
                                >
                            </div>
                        </template>
                        <template #celda-precio_centavos="{ fila }">
                            <span class="tabular-nums">{{
                                formatearCentavos(fila.precio_centavos)
                            }}</span>
                        </template>
                        <template #celda-precio_neto_centavos="{ fila }">
                            <span class="tabular-nums">{{
                                formatearCentavos(fila.precio_neto_centavos)
                            }}</span>
                        </template>
                        <template #celda-comision_estimada_centavos="{ fila }">
                            <span class="tabular-nums">{{
                                formatearCentavos(
                                    fila.comision_estimada_centavos,
                                )
                            }}</span>
                        </template>
                        <template #celda-margen="{ fila }">
                            <span
                                class="tabular-nums"
                                :class="claseMargen(fila.margen)"
                                >{{ formatearPorcentaje(fila.margen) }}</span
                            >
                        </template>
                        <template #celda-markup="{ fila }">
                            <span class="tabular-nums">{{
                                formatearPorcentaje(fila.markup)
                            }}</span>
                        </template>
                        <template #celda-margen_despues_comision="{ fila }">
                            <span
                                class="tabular-nums"
                                :class="
                                    claseMargen(fila.margen_despues_comision)
                                "
                                >{{
                                    formatearPorcentaje(
                                        fila.margen_despues_comision,
                                    )
                                }}</span
                            >
                        </template>
                    </DataTable>
                </section>
            </template>
        </div>
    </div>
</template>
