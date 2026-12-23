<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Truck } from '@lucide/vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/admin/tienda/metodos-envio';
import type { ColumnaTabla } from '@/types';

type MetodoFila = {
    id: number;
    nombre: string;
    clave: string;
    tipo: string;
    activo: boolean;
    zonas: number;
    envio_gratis_desde_centavos: number | null;
};

defineProps<{ metodos: MetodoFila[]; puedeGestionar: boolean }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Métodos de envío', href: index() }] },
});

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Método' },
    { clave: 'tipo', titulo: 'Tipo' },
    {
        clave: 'zonas',
        titulo: 'Zonas',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'envio_gratis_desde_centavos',
        titulo: 'Gratis desde',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'activo', titulo: 'Estado' },
];
</script>

<template>
    <Head title="Métodos de envío" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Métodos de envío"
            descripcion="Paquetería por zona (códigos postales) con tarifas por peso o importe, y recolección en tienda. Sin tarifas precargadas."
        >
            <template v-if="puedeGestionar" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()"><Plus /> Nuevo método</Link>
                </Button>
            </template>
        </PageHeader>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="metodos"
                etiqueta="Métodos de envío"
            >
                <template #celda-nombre="{ fila }">
                    <Link
                        v-if="puedeGestionar"
                        :href="edit(fila.id)"
                        class="font-medium hover:underline"
                        >{{ fila.nombre }}</Link
                    >
                    <span v-else class="font-medium">{{ fila.nombre }}</span>
                    <span class="ml-2 font-mono text-muted-foreground">{{
                        fila.clave
                    }}</span>
                </template>
                <template #celda-envio_gratis_desde_centavos="{ fila }">
                    <span data-numerico>{{
                        fila.envio_gratis_desde_centavos
                            ? formatearCentavos(
                                  fila.envio_gratis_desde_centavos,
                              )
                            : '—'
                    }}</span>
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
                        titulo="Aún no hay métodos de envío"
                    />
                </template>
            </DataTable>
        </div>
    </div>
</template>
