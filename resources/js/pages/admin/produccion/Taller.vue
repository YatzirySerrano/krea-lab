<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { formatearCantidad } from '@/components/inventario/formato';
import { claseSelect } from '@/components/maquinaria/presentacion';
import { tonoEstadoOrden } from '@/components/produccion/ordenes';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { taller } from '@/routes/admin/produccion';
import {
    iniciar,
    pausar,
    reanudar,
    show,
} from '@/routes/admin/produccion/ordenes';
import { store as registrarTiempo } from '@/routes/admin/produccion/tiempos';
import type { OpcionId, OrdenTaller } from '@/types/produccion';

/**
 * Captura de avance en taller (tableta de 768 px): botones grandes, minutos en lugar de horas exactas.
 * Sin costos: el servidor no los envía.
 */
const props = defineProps<{
    ordenes: OrdenTaller[];
    empleados: OpcionId[];
    puedeEjecutar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pantalla de taller', href: taller() }],
    },
});

const accion = useForm({});
const ordenActual = ref<OrdenTaller | null>(null);
const modo = ref<'tiempo' | 'pausa' | null>(null);
const abierto = computed({
    get: () => modo.value !== null,
    set: (valor: boolean) => {
        if (!valor) {
            modo.value = null;
        }
    },
});

const formularioTiempo = useForm({
    tipo: 'mano_obra' as 'maquina' | 'mano_obra',
    minutos: '30',
    empleado_id: '',
    operacion_receta_id: '',
});
const formularioPausa = useForm({ motivo: '' });

const minutosRapidos = ['15', '30', '60', '120'];

function abrirTiempo(orden: OrdenTaller, tipo: 'maquina' | 'mano_obra'): void {
    ordenActual.value = orden;
    formularioTiempo.reset();
    formularioTiempo.clearErrors();
    formularioTiempo.tipo = tipo;
    formularioTiempo.operacion_receta_id = orden.operaciones[0]
        ? String(orden.operaciones[0].id)
        : '';
    modo.value = 'tiempo';
}

function abrirPausa(orden: OrdenTaller): void {
    ordenActual.value = orden;
    formularioPausa.reset();
    formularioPausa.clearErrors();
    modo.value = 'pausa';
}

const alTerminar = {
    preserveScroll: true,
    onSuccess: () => {
        modo.value = null;
    },
};

function enviar(): void {
    if (!ordenActual.value) {
        return;
    }

    if (modo.value === 'pausa') {
        formularioPausa.submit(pausar(ordenActual.value.id), alTerminar);

        return;
    }

    formularioTiempo
        .transform((d) => ({
            tipo: d.tipo,
            minutos: d.minutos,
            empleado_id: d.tipo === 'mano_obra' ? d.empleado_id || null : null,
            operacion_receta_id:
                d.tipo === 'maquina' ? d.operacion_receta_id || null : null,
        }))
        .submit(registrarTiempo(ordenActual.value.id), alTerminar);
}

const claseBotonGrande = 'h-12 min-w-32 text-base';
const hayOrdenes = computed(() => props.ordenes.length > 0);
</script>

<template>
    <Head title="Pantalla de taller" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Pantalla de taller"
            descripcion="Inicia, pausa y registra el tiempo de las órdenes liberadas. Lo demás se captura en el detalle de la orden."
        />

        <div class="flex flex-col gap-3 px-4 pb-8 md:px-6">
            <p
                v-if="!hayOrdenes"
                class="rounded-md border bg-surface px-4 py-8 text-center text-base text-muted-foreground"
            >
                No hay órdenes liberadas, en proceso ni en pausa.
            </p>

            <article
                v-for="orden in ordenes"
                :key="orden.id"
                class="flex flex-col gap-3 rounded-md border bg-surface p-4"
            >
                <header
                    class="flex flex-wrap items-start justify-between gap-2"
                >
                    <div>
                        <Link
                            :href="show(orden.id)"
                            class="font-mono text-lg font-semibold hover:underline"
                            >{{ orden.folio }}</Link
                        >
                        <p class="text-base">
                            {{ orden.producto
                            }}{{ orden.variante ? ` · ${orden.variante}` : '' }}
                        </p>
                        <p class="text-sm text-muted-foreground tabular-nums">
                            {{ formatearCantidad(orden.cantidad_planeada) }}
                            piezas ·
                            {{ orden.maquina?.nombre ?? 'Sin máquina' }}
                        </p>
                        <p
                            v-if="orden.motivo_pausa"
                            class="text-sm text-danger"
                        >
                            {{ orden.motivo_pausa }}
                        </p>
                    </div>
                    <IndicadorEstado
                        :etiqueta="orden.estado_etiqueta"
                        :tono="tonoEstadoOrden(orden.estado)"
                    />
                </header>

                <div v-if="puedeEjecutar" class="flex flex-wrap gap-2">
                    <Button
                        v-if="orden.estado === 'en_cola'"
                        :class="claseBotonGrande"
                        :disabled="accion.processing"
                        @click="
                            accion.submit(iniciar(orden.id), {
                                preserveScroll: true,
                            })
                        "
                        >Iniciar</Button
                    >
                    <Button
                        v-if="orden.estado === 'pausada'"
                        :class="claseBotonGrande"
                        :disabled="accion.processing"
                        @click="
                            accion.submit(reanudar(orden.id), {
                                preserveScroll: true,
                            })
                        "
                        >Reanudar</Button
                    >
                    <template v-if="orden.estado === 'en_proceso'">
                        <Button
                            :class="claseBotonGrande"
                            @click="abrirTiempo(orden, 'mano_obra')"
                            >Mi tiempo</Button
                        >
                        <Button
                            v-if="orden.operaciones.length > 0"
                            variant="outline"
                            :class="claseBotonGrande"
                            @click="abrirTiempo(orden, 'maquina')"
                            >Tiempo de máquina</Button
                        >
                        <Button
                            variant="outline"
                            :class="claseBotonGrande"
                            @click="abrirPausa(orden)"
                            >Pausar</Button
                        >
                    </template>
                </div>
            </article>
        </div>

        <Dialog v-model:open="abierto">
            <DialogContent class="sm:max-w-md">
                <form
                    v-if="ordenActual"
                    class="flex flex-col gap-4"
                    novalidate
                    @submit.prevent="enviar"
                >
                    <DialogHeader>
                        <DialogTitle>
                            {{
                                modo === 'pausa'
                                    ? `Pausar ${ordenActual.folio}`
                                    : `Tiempo en ${ordenActual.folio}`
                            }}
                        </DialogTitle>
                    </DialogHeader>

                    <template v-if="modo === 'pausa'">
                        <label class="flex flex-col gap-1 text-base">
                            Motivo
                            <Input
                                v-model="formularioPausa.motivo"
                                maxlength="500"
                                class="h-12 text-base"
                            />
                        </label>
                        <p
                            v-if="formularioPausa.errors.motivo"
                            class="text-sm text-danger"
                        >
                            {{ formularioPausa.errors.motivo }}
                        </p>
                    </template>

                    <template v-else>
                        <label
                            v-if="formularioTiempo.tipo === 'mano_obra'"
                            class="flex flex-col gap-1 text-base"
                        >
                            Empleado
                            <select
                                v-model="formularioTiempo.empleado_id"
                                :class="[claseSelect, 'h-12 text-base']"
                            >
                                <option value="" disabled>Selecciona</option>
                                <option
                                    v-for="e in empleados"
                                    :key="e.id"
                                    :value="String(e.id)"
                                >
                                    {{ e.nombre }}
                                </option>
                            </select>
                        </label>
                        <label v-else class="flex flex-col gap-1 text-base">
                            Operación
                            <select
                                v-model="formularioTiempo.operacion_receta_id"
                                :class="[claseSelect, 'h-12 text-base']"
                            >
                                <option
                                    v-for="op in ordenActual.operaciones"
                                    :key="op.id"
                                    :value="String(op.id)"
                                >
                                    {{ op.nombre }}
                                </option>
                            </select>
                        </label>
                        <fieldset class="flex flex-col gap-2">
                            <legend class="mb-1 text-base">
                                Minutos trabajados hasta ahora
                            </legend>
                            <div class="flex flex-wrap gap-2">
                                <Button
                                    v-for="m in minutosRapidos"
                                    :key="m"
                                    type="button"
                                    :variant="
                                        formularioTiempo.minutos === m
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="h-12 min-w-16 text-base"
                                    @click="formularioTiempo.minutos = m"
                                    >{{ m }}</Button
                                >
                            </div>
                            <Input
                                v-model="formularioTiempo.minutos"
                                inputmode="numeric"
                                class="h-12 text-right text-base tabular-nums"
                                aria-label="Minutos"
                            />
                        </fieldset>
                        <p
                            v-for="(error, campo) in formularioTiempo.errors"
                            :key="campo"
                            class="text-sm text-danger"
                        >
                            {{ error }}
                        </p>
                    </template>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            class="h-12 text-base"
                            @click="modo = null"
                            >Cerrar</Button
                        >
                        <Button
                            type="submit"
                            class="h-12 text-base"
                            :disabled="
                                formularioTiempo.processing ||
                                formularioPausa.processing
                            "
                        >
                            <Spinner
                                v-if="
                                    formularioTiempo.processing ||
                                    formularioPausa.processing
                                "
                            />
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
