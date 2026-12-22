<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import CalendarioAusencias from '@/components/personal/CalendarioAusencias.vue';
import DialogoSolicitudAusencia from '@/components/personal/DialogoSolicitudAusencia.vue';
import TablaAusencias from '@/components/personal/TablaAusencias.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/admin/personal/ausencias';
import type { OpcionSelector, Paginador } from '@/types';
import type { AusenciaCalendario, SolicitudAusencia } from '@/types/personal';

const props = defineProps<{
    solicitudes: Paginador<SolicitudAusencia>;
    calendario: AusenciaCalendario[];
    mes: string;
    filtros: { mes: string; estado: string; tipo: string; empleado: string };
    opciones: {
        estados: OpcionSelector[];
        tipos: OpcionSelector[];
        empleados: OpcionSelector[];
        empleadosActivos: OpcionSelector[];
    };
    puedeSolicitar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Ausencias', href: index() }],
    },
});

function filtrar(cambios: Partial<typeof props.filtros>): void {
    const consulta = Object.fromEntries(
        Object.entries({ ...props.filtros, ...cambios }).filter(
            ([, valor]) => valor !== '',
        ),
    );

    router.get(index.url(), consulta, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const hayFiltros = computed(
    () =>
        props.filtros.estado !== '' ||
        props.filtros.tipo !== '' ||
        props.filtros.empleado !== '',
);

const dialogo = ref(false);
</script>

<template>
    <Head title="Ausencias" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Vacaciones, permisos y ausencias"
            descripcion="Solicitudes del mes con su calendario. Los días se cuentan como días naturales; no se calculan saldos de vacaciones de ley."
        >
            <template v-if="puedeSolicitar" #acciones>
                <Button size="sm" @click="dialogo = true">
                    <Plus />
                    Registrar solicitud
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-4 md:px-6">
            <div class="flex flex-wrap items-center gap-2">
                <SelectorFiltro
                    :model-value="filtros.empleado"
                    :opciones="opciones.empleados"
                    etiqueta="Filtrar por empleado"
                    texto-todos="Todos los empleados"
                    @update:model-value="(empleado) => filtrar({ empleado })"
                />
                <SelectorFiltro
                    :model-value="filtros.tipo"
                    :opciones="opciones.tipos"
                    etiqueta="Filtrar por tipo"
                    texto-todos="Todos los tipos"
                    @update:model-value="(tipo) => filtrar({ tipo })"
                />
                <SelectorFiltro
                    :model-value="filtros.estado"
                    :opciones="opciones.estados"
                    etiqueta="Filtrar por estado"
                    texto-todos="Todos los estados"
                    @update:model-value="(estado) => filtrar({ estado })"
                />
            </div>

            <CalendarioAusencias
                :mes="mes"
                :ausencias="calendario"
                @cambiar-mes="(nuevo) => filtrar({ mes: nuevo })"
            />

            <section
                class="rounded-md border bg-surface"
                aria-labelledby="titulo-solicitudes"
            >
                <h2
                    id="titulo-solicitudes"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Solicitudes que tocan el mes
                </h2>
                <TablaAusencias
                    :solicitudes="solicitudes.data"
                    mostrar-empleado
                    :titulo-vacio="
                        hayFiltros
                            ? 'Ninguna solicitud coincide con los filtros'
                            : 'Sin solicitudes en este mes'
                    "
                />
                <Paginacion :paginador="solicitudes" />
            </section>
        </div>

        <DialogoSolicitudAusencia
            v-model:open="dialogo"
            :tipos="opciones.tipos"
            :empleados="opciones.empleadosActivos"
        />
    </div>
</template>
