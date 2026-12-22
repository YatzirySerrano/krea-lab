<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Calculator } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import { formatearCentavos } from '@/components/inventario/formato';
import { formatearPorcentaje } from '@/components/maquinaria/presentacion';
import { index, show } from '@/routes/admin/produccion/costeo';
import type { ColumnaTabla, Paginador } from '@/types';
import type { CosteoFila, VarianteConMargen } from '@/types/produccion';

const props = defineProps<{
    recetas: Paginador<CosteoFila>;
    filtros: { buscar: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Costeo', href: index() }],
    },
});

const hayFiltros = computed(() => props.filtros.buscar !== '');

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Receta' },
    { clave: 'estado', titulo: 'Cálculo' },
    {
        clave: 'costo_unitario_centavos',
        titulo: 'Costo unitario',
        alineacion: 'derecha',
    },
    {
        clave: 'precio',
        titulo: 'Precio',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'margen', titulo: 'Margen', alineacion: 'derecha' },
];

/** Rango de un valor entre variantes: una cifra si coinciden. */
function rango(
    variantes: VarianteConMargen[],
    obtener: (variante: VarianteConMargen) => number | null,
    formatear: (valor: number) => string,
): string {
    const valores = variantes
        .map(obtener)
        .filter((valor): valor is number => valor !== null);

    if (valores.length === 0) {
        return '—';
    }

    const minimo = Math.min(...valores);
    const maximo = Math.max(...valores);

    return minimo === maximo
        ? formatear(minimo)
        : `${formatear(minimo)} – ${formatear(maximo)}`;
}

function margenMinimo(variantes: VarianteConMargen[]): number | null {
    const valores = variantes
        .map((variante) => variante.margen)
        .filter((valor): valor is string => valor !== null)
        .map(Number);

    return valores.length > 0 ? Math.min(...valores) : null;
}
</script>

<template>
    <Head title="Costeo" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Costeo"
            descripcion="Costo estándar por unidad de la versión activa de cada receta, con tarifas vigentes y costo promedio de inventario."
        />

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por receta o producto"
        />

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="recetas.data"
                etiqueta="Costo estándar por receta"
            >
                <template #celda-nombre="{ fila }">
                    <div class="min-w-0">
                        <Link
                            :href="show(fila.id)"
                            class="font-medium text-foreground hover:underline"
                            >{{ fila.nombre }}</Link
                        >
                        <span class="block text-xs text-muted-foreground"
                            >{{ fila.producto }} · versión
                            {{ fila.version }}</span
                        >
                    </div>
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="
                            fila.completo
                                ? 'Completo'
                                : `${fila.faltantes} ${fila.faltantes === 1 ? 'dato faltante' : 'datos faltantes'}`
                        "
                        :tono="fila.completo ? 'exito' : 'advertencia'"
                    />
                </template>
                <template #celda-costo_unitario_centavos="{ fila }">
                    <span class="tabular-nums">{{
                        formatearCentavos(fila.costo_unitario_centavos)
                    }}</span>
                </template>
                <template #celda-precio="{ fila }">
                    <span class="tabular-nums">{{
                        rango(
                            fila.variantes,
                            (variante) => variante.precio_centavos,
                            formatearCentavos,
                        )
                    }}</span>
                </template>
                <template #celda-margen="{ fila }">
                    <span
                        class="tabular-nums"
                        :class="
                            (margenMinimo(fila.variantes) ?? 0) < 0
                                ? 'text-destructive'
                                : undefined
                        "
                        >{{
                            rango(
                                fila.variantes,
                                (variante) =>
                                    variante.margen === null
                                        ? null
                                        : Number(variante.margen),
                                (valor) => formatearPorcentaje(String(valor)),
                            )
                        }}</span
                    >
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Calculator"
                        :titulo="
                            hayFiltros
                                ? 'Ninguna receta coincide con la búsqueda'
                                : 'No hay recetas con versión activa'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Prueba con otra búsqueda.'
                                : 'Activa una versión de receta para calcular su costo estándar.'
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="recetas" />
        </div>
    </div>
</template>
