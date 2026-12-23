<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { BadgePercent, Plus } from '@lucide/vue';
import { ref, watch } from 'vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { claseInput } from '@/components/finanzas/estados';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create, edit, index } from '@/routes/admin/punto-venta/promociones';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';

type PromocionFila = {
    id: number;
    nombre: string;
    descuento: string;
    alcance: string;
    vigencia: string;
    canales: string;
    requiere_cupon: boolean;
    cupones: number;
    usos: number;
    limite: number | null;
    activa: boolean;
};

const props = defineProps<{
    promociones: Paginador<PromocionFila>;
    filtros: { buscar: string; estado: string };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Promociones', href: index() }] },
});

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Promoción' },
    { clave: 'descuento', titulo: 'Descuento', alineacion: 'derecha' },
    { clave: 'vigencia', titulo: 'Vigencia', ocultarEnMovil: true },
    { clave: 'canales', titulo: 'Canales', ocultarEnMovil: true },
    { clave: 'usos', titulo: 'Usos', alineacion: 'derecha' },
    { clave: 'estado', titulo: 'Estado' },
];

const estados: OpcionSelector[] = [
    { valor: 'activa', etiqueta: 'Activas' },
    { valor: 'inactiva', etiqueta: 'Inactivas' },
];
const filtros = ref({ ...props.filtros });
const aplicarFiltros = useDebounceFn(
    () =>
        router.get(index.url(), filtros.value, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        }),
    300,
);

watch(filtros, () => void aplicarFiltros(), { deep: true });
</script>

<template>
    <Head title="Promociones" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Promociones y cupones"
            descripcion="Descuentos por porcentaje o monto fijo, por pedido, producto, categoría o colección. La vigencia se muestra en hora comercial."
        >
            <template #acciones>
                <Button as-child size="sm">
                    <Link :href="create()"><Plus />Nueva promoción</Link>
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-wrap gap-2 px-4 py-3 md:px-6">
            <Input
                v-model="filtros.buscar"
                placeholder="Buscar por nombre"
                aria-label="Buscar por nombre"
                :class="[claseInput, 'w-60']"
            />
            <SelectorFiltro
                v-model="filtros.estado"
                :opciones="estados"
                etiqueta="Estado"
            />
        </div>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="promociones.data"
                etiqueta="Promociones"
            >
                <template #celda-nombre="{ fila }">
                    <Link
                        :href="edit(fila.id)"
                        class="underline-offset-2 hover:underline"
                        >{{ fila.nombre }}</Link
                    >
                    <span class="block text-xs text-muted-foreground">
                        {{ fila.alcance }}
                        <template v-if="fila.requiere_cupon">
                            · {{ fila.cupones }} cupón(es)</template
                        >
                    </span>
                </template>
                <template #celda-usos="{ fila }">
                    <span class="tabular-nums"
                        >{{ fila.usos
                        }}<template v-if="fila.limite">
                            / {{ fila.limite }}</template
                        ></span
                    >
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.activa ? 'Activa' : 'Inactiva'"
                        :tono="fila.activa ? 'exito' : 'neutro'"
                    />
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="BadgePercent"
                        titulo="Sin promociones"
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="promociones" />
        </div>
    </div>
</template>
