<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Users } from '@lucide/vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/admin/comercial/clientes';
import type { ColumnaTabla, Paginador } from '@/types';

type ClienteFila = {
    id: number;
    nombre: string;
    correo: string | null;
    telefono: string | null;
    tipo_persona: string;
    con_cuenta: boolean;
    pedidos: number;
    activo: boolean;
};

defineProps<{
    clientes: Paginador<ClienteFila>;
    filtros: { buscar: string };
    puedeCrear: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Clientes', href: index() }] },
});

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Cliente' },
    { clave: 'correo', titulo: 'Correo', ocultarEnMovil: true },
    { clave: 'telefono', titulo: 'Teléfono', ocultarEnMovil: true },
    { clave: 'tipo_persona', titulo: 'Tipo', ocultarEnMovil: true },
    { clave: 'con_cuenta', titulo: 'Cuenta en tienda', ocultarEnMovil: true },
    { clave: 'pedidos', titulo: 'Pedidos', alineacion: 'derecha' },
    { clave: 'activo', titulo: 'Estado' },
];
</script>

<template>
    <Head title="Clientes" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Clientes"
            descripcion="Clientes de la tienda y del mostrador. Los datos fiscales son informativos."
        >
            <template v-if="puedeCrear" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()"><Plus />Nuevo cliente</Link>
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por nombre, correo, teléfono o RFC"
        />

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="clientes.data"
                etiqueta="Clientes"
            >
                <template #celda-nombre="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="font-medium hover:underline"
                        >{{ fila.nombre }}</Link
                    >
                </template>
                <template #celda-con_cuenta="{ fila }">{{
                    fila.con_cuenta ? 'Sí' : 'No'
                }}</template>
                <template #celda-activo="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.activo ? 'Activo' : 'Inactivo'"
                        :tono="fila.activo ? 'exito' : 'neutro'"
                    />
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Users"
                        :titulo="
                            filtros.buscar
                                ? 'Ningún cliente coincide'
                                : 'Aún no hay clientes'
                        "
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="clientes" />
        </div>
    </div>
</template>
