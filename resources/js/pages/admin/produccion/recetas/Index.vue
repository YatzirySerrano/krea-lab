<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ClipboardList, Plus } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { Button } from '@/components/ui/button';
import { show as costeoReceta } from '@/routes/admin/produccion/costeo';
import { create, index, show } from '@/routes/admin/produccion/recetas';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { RecetaFila } from '@/types/produccion';

const props = defineProps<{
    recetas: Paginador<RecetaFila>;
    filtros: { buscar: string; estado: string };
    permisos: { editar: boolean; verCosteo: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Recetas', href: index() }],
    },
});

const opcionesEstado: OpcionSelector[] = [
    { valor: 'activas', etiqueta: 'Activas' },
    { valor: 'inactivas', etiqueta: 'Inactivas' },
    { valor: 'sin_version_activa', etiqueta: 'Sin versión activa' },
];

const hayFiltros = computed(
    () => props.filtros.buscar !== '' || props.filtros.estado !== '',
);

const columnas = computed<ColumnaTabla[]>(() => [
    { clave: 'nombre', titulo: 'Receta' },
    { clave: 'producto', titulo: 'Producto', ocultarEnMovil: true },
    { clave: 'version_activa', titulo: 'Versión activa' },
    {
        clave: 'versiones',
        titulo: 'Versiones',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'activo', titulo: 'Estado' },
    ...(props.permisos.verCosteo
        ? [
              {
                  clave: 'acciones',
                  titulo: 'Costo',
                  alineacion: 'derecha' as const,
              },
          ]
        : []),
]);
</script>

<template>
    <Head title="Recetas" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Recetas"
            descripcion="Materiales, empaque y operaciones por producto. Las versiones usadas no se modifican: los cambios crean una versión nueva."
        >
            <template v-if="permisos.editar" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Nueva receta
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por receta o producto"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.estado"
                    :opciones="opcionesEstado"
                    etiqueta="Filtrar por estado"
                    texto-todos="Todas"
                    @update:model-value="(estado) => aplicar({ estado })"
                />
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="recetas.data"
                etiqueta="Listado de recetas"
            >
                <template #celda-nombre="{ fila }">
                    <div class="min-w-0">
                        <Link
                            :href="show(fila.id)"
                            class="font-medium text-foreground hover:underline"
                            >{{ fila.nombre }}</Link
                        >
                        <span
                            class="block text-xs text-muted-foreground md:hidden"
                            >{{ fila.producto }}</span
                        >
                    </div>
                </template>
                <template #celda-producto="{ fila }">
                    <div class="min-w-0">
                        <span class="block">{{ fila.producto }}</span>
                        <span class="block text-xs text-muted-foreground">{{
                            fila.variante ?? 'Todas las variantes'
                        }}</span>
                    </div>
                </template>
                <template #celda-version_activa="{ fila }">
                    <div v-if="fila.version_activa !== null" class="min-w-0">
                        <span class="block tabular-nums"
                            >Versión {{ fila.version_activa }}</span
                        >
                        <span
                            v-if="fila.vigente_desde"
                            class="block text-xs text-muted-foreground"
                            >Desde {{ fila.vigente_desde }}</span
                        >
                    </div>
                    <IndicadorEstado
                        v-else
                        etiqueta="Sin versión activa"
                        tono="advertencia"
                    />
                </template>
                <template #celda-versiones="{ fila }">
                    <span class="tabular-nums">{{ fila.versiones }}</span>
                </template>
                <template #celda-activo="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.activo ? 'Activa' : 'Inactiva'"
                        :tono="fila.activo ? 'exito' : 'neutro'"
                    />
                </template>
                <template #celda-acciones="{ fila }">
                    <Link
                        v-if="fila.versiones > 0"
                        :href="costeoReceta(fila.id)"
                        class="text-compacto font-medium text-foreground hover:underline"
                        >Ver costo</Link
                    >
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="ClipboardList"
                        :titulo="
                            hayFiltros
                                ? 'Ninguna receta coincide con los filtros'
                                : 'Aún no hay recetas'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Prueba con otra búsqueda o limpia los filtros.'
                                : 'Crea una receta para registrar los materiales y operaciones de un producto.'
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="recetas" />
        </div>
    </div>
</template>
