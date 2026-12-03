<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Package, Plus } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import {
    formatearCentavos,
    tonoEstadoProducto,
} from '@/components/catalogo/importes';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/admin/catalogo/productos';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type {
    OpcionCategoria,
    OpcionEnum,
    OpcionSimple,
    ProductoFila,
} from '@/types/catalogo';

const props = defineProps<{
    productos: Paginador<ProductoFila>;
    filtros: {
        buscar: string;
        categoria: string;
        estado: string;
        tipo: string;
        coleccion: string;
    };
    categorias: OpcionCategoria[];
    colecciones: OpcionSimple[];
    estados: OpcionEnum[];
    tipos: OpcionEnum[];
    puedeCrear: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Productos', href: index() }],
    },
});

const opcionesCategoria = computed<OpcionSelector[]>(() =>
    props.categorias.map((categoria) => ({
        valor: String(categoria.id),
        etiqueta: categoria.ruta,
    })),
);
const opcionesColeccion = computed<OpcionSelector[]>(() =>
    props.colecciones.map((coleccion) => ({
        valor: String(coleccion.id),
        etiqueta: coleccion.nombre,
    })),
);

const hayFiltros = computed(() =>
    Object.values(props.filtros).some((valor) => valor !== ''),
);

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Producto' },
    { clave: 'categoria', titulo: 'Categoría', ocultarEnMovil: true },
    { clave: 'tipo', titulo: 'Tipo', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    {
        clave: 'variantes',
        titulo: 'Variantes',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'precio_desde_centavos', titulo: 'Precio', alineacion: 'derecha' },
    { clave: 'actualizado', titulo: 'Actualizado', ocultarEnMovil: true },
];
</script>

<template>
    <Head title="Productos" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Productos"
            descripcion="Catálogo comercial: productos, variantes, precios y publicación."
        >
            <template v-if="puedeCrear" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Nuevo producto
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por nombre o SKU"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.estado"
                    :opciones="estados"
                    etiqueta="Estado"
                    texto-todos="Todos los estados"
                    @update:model-value="aplicar({ estado: $event })"
                />
                <SelectorFiltro
                    :model-value="filtros.tipo"
                    :opciones="tipos"
                    etiqueta="Tipo"
                    texto-todos="Todos los tipos"
                    @update:model-value="aplicar({ tipo: $event })"
                />
                <SelectorFiltro
                    :model-value="filtros.categoria"
                    :opciones="opcionesCategoria"
                    etiqueta="Categoría"
                    texto-todos="Todas las categorías"
                    @update:model-value="aplicar({ categoria: $event })"
                />
                <SelectorFiltro
                    v-if="opcionesColeccion.length > 0"
                    :model-value="filtros.coleccion"
                    :opciones="opcionesColeccion"
                    etiqueta="Colección"
                    texto-todos="Todas las colecciones"
                    @update:model-value="aplicar({ coleccion: $event })"
                />
            </template>
        </BarraFiltros>

        <div class="flex flex-col gap-3 pb-4 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="productos.data"
                etiqueta="Listado de productos"
            >
                <template #celda-nombre="{ fila }">
                    <div class="min-w-0 whitespace-normal">
                        <Link
                            :href="edit(fila.id)"
                            class="font-medium text-foreground hover:underline"
                            >{{ fila.nombre }}</Link
                        >
                        <span
                            v-if="fila.sku"
                            class="block font-mono text-xs text-muted-foreground"
                            >{{ fila.sku }}</span
                        >
                    </div>
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonoEstadoProducto(fila.estado)"
                    />
                </template>
                <template #celda-precio_desde_centavos="{ fila }">
                    {{ formatearCentavos(fila.precio_desde_centavos) }}
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Package"
                        :titulo="
                            hayFiltros
                                ? 'Ningún producto coincide con los filtros'
                                : 'Aún no hay productos'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Ajusta la búsqueda o limpia los filtros.'
                                : 'Crea el primer producto para empezar el catálogo.'
                        "
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="productos" />
        </div>
    </div>
</template>
