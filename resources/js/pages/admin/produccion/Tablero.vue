<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Tablet } from '@lucide/vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { formatearCantidad } from '@/components/inventario/formato';
import {
    claseEncabezadoSeccion,
    claseSeccion,
    tonoEstadoMaquina,
} from '@/components/maquinaria/presentacion';
import { Button } from '@/components/ui/button';
import { tablero, taller } from '@/routes/admin/produccion';
import { create, show } from '@/routes/admin/produccion/ordenes';
import type { ColumnaTablero, MaquinaTablero } from '@/types/produccion';

defineProps<{
    columnas: ColumnaTablero[];
    maquinas: MaquinaTablero[];
    puedeCrear: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Tablero de producción', href: tablero() }],
    },
});
</script>

<template>
    <Head title="Tablero de producción" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Tablero de producción"
            descripcion="Órdenes abiertas por estado, ordenadas por prioridad y fecha compromiso. Las máquinas fuera de operación bloquean el inicio."
        >
            <template #acciones>
                <Button as-child size="sm" variant="outline">
                    <Link :href="taller()">
                        <Tablet />
                        Pantalla de taller
                    </Link>
                </Button>
                <Button v-if="puedeCrear" as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Orden para stock
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 px-4 pb-8 md:px-6">
            <section :class="claseSeccion" aria-labelledby="seccion-maquinas">
                <div :class="claseEncabezadoSeccion">
                    <h2 id="seccion-maquinas" class="text-compacto font-medium">
                        Máquinas
                    </h2>
                </div>
                <ul
                    class="grid gap-x-6 gap-y-2 px-4 py-3 text-compacto sm:grid-cols-2 lg:grid-cols-4"
                >
                    <li
                        v-for="maquina in maquinas"
                        :key="maquina.id"
                        class="flex flex-col"
                    >
                        <span class="font-medium">{{ maquina.nombre }}</span>
                        <span class="flex items-center gap-2">
                            <IndicadorEstado
                                :etiqueta="
                                    maquina.orden_en_proceso
                                        ? `Ocupada · ${maquina.orden_en_proceso}`
                                        : maquina.estado_etiqueta
                                "
                                :tono="
                                    maquina.orden_en_proceso
                                        ? 'info'
                                        : tonoEstadoMaquina(maquina.estado)
                                "
                            />
                        </span>
                    </li>
                    <li
                        v-if="maquinas.length === 0"
                        class="text-muted-foreground"
                    >
                        No hay máquinas registradas.
                    </li>
                </ul>
            </section>

            <div class="grid gap-3 md:grid-cols-3 xl:grid-cols-6">
                <section
                    v-for="columna in columnas"
                    :key="columna.estado"
                    :class="claseSeccion"
                    :aria-label="columna.etiqueta"
                >
                    <div :class="claseEncabezadoSeccion">
                        <h2 class="text-compacto font-medium">
                            {{ columna.etiqueta }}
                        </h2>
                        <span
                            class="text-xs text-muted-foreground tabular-nums"
                            >{{ columna.ordenes.length }}</span
                        >
                    </div>
                    <ul class="flex flex-col divide-y">
                        <li
                            v-for="orden in columna.ordenes"
                            :key="orden.id"
                            class="px-3 py-2 text-compacto"
                        >
                            <Link
                                :href="show(orden.id)"
                                class="font-mono font-medium hover:underline"
                                >{{ orden.folio }}</Link
                            >
                            <span class="block">{{ orden.producto }}</span>
                            <span
                                class="block text-xs text-muted-foreground tabular-nums"
                            >
                                {{ formatearCantidad(orden.cantidad_planeada) }}
                                pzas · prioridad
                                {{ orden.prioridad_etiqueta.toLowerCase() }}
                                <template v-if="orden.fecha_compromiso">
                                    · {{ orden.fecha_compromiso }}</template
                                >
                            </span>
                            <span
                                v-if="orden.maquina"
                                class="block text-xs text-muted-foreground"
                                >{{ orden.maquina }}</span
                            >
                            <span
                                v-if="orden.motivo_pausa"
                                class="block text-xs text-danger"
                                >{{ orden.motivo_pausa }}</span
                            >
                        </li>
                        <li
                            v-if="columna.ordenes.length === 0"
                            class="px-3 py-3 text-xs text-muted-foreground"
                        >
                            Sin órdenes.
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </div>
</template>
