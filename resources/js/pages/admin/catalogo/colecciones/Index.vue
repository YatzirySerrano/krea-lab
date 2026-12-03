<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Rows3 } from '@lucide/vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/admin/catalogo/colecciones';
import type { ColumnaTabla, Paginador } from '@/types';
import type { ColeccionFila } from '@/types/catalogo';

defineProps<{
    colecciones: Paginador<ColeccionFila>;
    filtros: { buscar: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Colecciones', href: index() }],
    },
});

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Colección' },
    { clave: 'visible', titulo: 'Visibilidad' },
    { clave: 'destacada', titulo: 'Destacada', ocultarEnMovil: true },
    { clave: 'productos', titulo: 'Productos', alineacion: 'derecha' },
    {
        clave: 'orden',
        titulo: 'Orden',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
];
</script>

<template>
    <Head title="Colecciones" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Colecciones"
            descripcion="Agrupaciones comerciales de productos con su propio orden."
        >
            <template #acciones>
                <Button as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Nueva colección
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por nombre"
        />

        <div class="flex flex-col gap-3 pb-4 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="colecciones.data"
                etiqueta="Listado de colecciones"
            >
                <template #celda-nombre="{ fila }">
                    <Link
                        :href="edit(fila.id)"
                        class="font-medium text-foreground hover:underline"
                        >{{ fila.nombre }}</Link
                    >
                    <span
                        class="block font-mono text-xs text-muted-foreground"
                        >{{ fila.slug }}</span
                    >
                </template>
                <template #celda-visible="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.visible ? 'Visible' : 'Oculta'"
                        :tono="fila.visible ? 'exito' : 'neutro'"
                    />
                </template>
                <template #celda-destacada="{ fila }">
                    {{ fila.destacada ? 'Sí' : 'No' }}
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Rows3"
                        :titulo="
                            filtros.buscar
                                ? 'Ninguna colección coincide con la búsqueda'
                                : 'Aún no hay colecciones'
                        "
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="colecciones" />
        </div>
    </div>
</template>
