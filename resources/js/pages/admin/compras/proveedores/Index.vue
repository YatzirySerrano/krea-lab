<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Truck } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/admin/compras/proveedores';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { ProveedorFila } from '@/types/compras';

const props = defineProps<{
    proveedores: Paginador<ProveedorFila>;
    filtros: { buscar: string; estado: string };
    puedeGestionar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Proveedores', href: index() }],
    },
});

const opcionesEstado: OpcionSelector[] = [
    { valor: 'activos', etiqueta: 'Activos' },
    { valor: 'inactivos', etiqueta: 'Inactivos' },
];

const hayFiltros = computed(
    () => props.filtros.buscar !== '' || props.filtros.estado !== '',
);

const columnas: ColumnaTabla[] = [
    { clave: 'nombre_comercial', titulo: 'Proveedor' },
    { clave: 'rfc', titulo: 'RFC', ocultarEnMovil: true },
    { clave: 'contacto', titulo: 'Contacto', ocultarEnMovil: true },
    {
        clave: 'articulos',
        titulo: 'Artículos',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'ordenes', titulo: 'Órdenes', alineacion: 'derecha' },
    { clave: 'activo', titulo: 'Estado' },
];
</script>

<template>
    <Head title="Proveedores" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Proveedores"
            descripcion="Proveedores de materiales y productos, sus contactos y los artículos que surten."
        >
            <template v-if="puedeGestionar" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Nuevo proveedor
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por nombre, razón social o RFC"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.estado"
                    :opciones="opcionesEstado"
                    etiqueta="Filtrar por estado"
                    texto-todos="Todos los estados"
                    @update:model-value="(estado) => aplicar({ estado })"
                />
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="proveedores.data"
                etiqueta="Listado de proveedores"
            >
                <template #celda-nombre_comercial="{ fila }">
                    <div class="min-w-0">
                        <Link
                            :href="show(fila.id)"
                            class="font-medium text-foreground hover:underline"
                            >{{ fila.nombre_comercial }}</Link
                        >
                        <span
                            v-if="fila.razon_social"
                            class="block text-xs text-muted-foreground"
                            >{{ fila.razon_social }}</span
                        >
                    </div>
                </template>
                <template #celda-rfc="{ fila }">
                    <span class="font-mono text-xs">{{ fila.rfc ?? '—' }}</span>
                </template>
                <template #celda-contacto="{ fila }">
                    <div class="min-w-0">
                        <span class="block">{{
                            fila.contacto_principal ?? fila.correo ?? '—'
                        }}</span>
                        <span
                            v-if="fila.telefono"
                            class="block text-xs text-muted-foreground"
                            >{{ fila.telefono }}</span
                        >
                    </div>
                </template>
                <template #celda-activo="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.activo ? 'Activo' : 'Inactivo'"
                        :tono="fila.activo ? 'exito' : 'neutro'"
                    />
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Truck"
                        :titulo="
                            hayFiltros
                                ? 'Ningún proveedor coincide con los filtros'
                                : 'Aún no hay proveedores'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Prueba con otra búsqueda o limpia los filtros.'
                                : undefined
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="proveedores" />
        </div>
    </div>
</template>
