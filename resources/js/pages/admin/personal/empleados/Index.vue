<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Users } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { tonoEstadoEmpleado } from '@/components/personal/formato';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/admin/personal/empleados';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { EmpleadoFila } from '@/types/personal';

const props = defineProps<{
    empleados: Paginador<EmpleadoFila>;
    filtros: {
        buscar: string;
        departamento: string;
        puesto: string;
        estado: string;
    };
    opciones: {
        departamentos: OpcionSelector[];
        puestos: OpcionSelector[];
        estados: OpcionSelector[];
    };
    puedeCrear: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Empleados', href: index() }],
    },
});

const hayFiltros = computed(() =>
    Object.values(props.filtros).some((valor) => valor !== ''),
);

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Empleado' },
    { clave: 'puesto', titulo: 'Puesto y departamento', ocultarEnMovil: true },
    { clave: 'contacto', titulo: 'Contacto laboral', ocultarEnMovil: true },
    { clave: 'jefe', titulo: 'Responsable', ocultarEnMovil: true },
    { clave: 'fecha_ingreso', titulo: 'Ingreso', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
];
</script>

<template>
    <Head title="Empleados" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Empleados"
            descripcion="Directorio del personal. Los datos personales, el expediente y los sueldos se consultan en la ficha según tus permisos."
        >
            <template v-if="puedeCrear" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Nuevo empleado
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por nombre, número o correo laboral"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.departamento"
                    :opciones="opciones.departamentos"
                    etiqueta="Filtrar por departamento"
                    texto-todos="Todos los departamentos"
                    @update:model-value="
                        (departamento) => aplicar({ departamento })
                    "
                />
                <SelectorFiltro
                    :model-value="filtros.puesto"
                    :opciones="opciones.puestos"
                    etiqueta="Filtrar por puesto"
                    texto-todos="Todos los puestos"
                    @update:model-value="(puesto) => aplicar({ puesto })"
                />
                <SelectorFiltro
                    :model-value="filtros.estado"
                    :opciones="opciones.estados"
                    etiqueta="Filtrar por estado"
                    texto-todos="Todos los estados"
                    @update:model-value="(estado) => aplicar({ estado })"
                />
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="empleados.data"
                etiqueta="Directorio de empleados"
            >
                <template #celda-nombre="{ fila }">
                    <div class="min-w-0">
                        <Link
                            :href="show(fila.id)"
                            class="font-medium text-foreground hover:underline"
                            >{{ fila.nombre }}</Link
                        >
                        <span
                            class="block font-mono text-xs text-muted-foreground"
                            >{{ fila.numero_empleado }}</span
                        >
                    </div>
                </template>
                <template #celda-puesto="{ fila }">
                    <div class="min-w-0">
                        <span class="block">{{ fila.puesto ?? '—' }}</span>
                        <span
                            v-if="fila.departamento"
                            class="block text-xs text-muted-foreground"
                            >{{ fila.departamento }}</span
                        >
                    </div>
                </template>
                <template #celda-contacto="{ fila }">
                    <div class="min-w-0">
                        <span class="block break-all">{{
                            fila.correo_laboral ?? '—'
                        }}</span>
                        <span
                            v-if="fila.telefono_laboral"
                            class="block text-xs text-muted-foreground"
                            >{{ fila.telefono_laboral }}</span
                        >
                    </div>
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonoEstadoEmpleado(fila.estado)"
                    />
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Users"
                        :titulo="
                            hayFiltros
                                ? 'Ningún empleado coincide con los filtros'
                                : 'Aún no hay empleados registrados'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Prueba con otra búsqueda o limpia los filtros.'
                                : 'Da de alta al personal para llevar su expediente, asistencia y ausencias.'
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="empleados" />
        </div>
    </div>
</template>
