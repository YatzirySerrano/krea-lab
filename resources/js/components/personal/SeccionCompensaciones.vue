<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import { formatearCentavos } from '@/components/inventario/formato';
import { claseSelect } from '@/components/personal/formato';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/admin/personal/empleados/compensaciones';
import type { ColumnaTabla, OpcionSelector } from '@/types';
import type { CompensacionEmpleado } from '@/types/personal';

const props = defineProps<{
    empleadoId: number;
    compensaciones: CompensacionEmpleado[];
    puedeGestionar: boolean;
    periodicidades: OpcionSelector[];
}>();

const columnas: ColumnaTabla[] = [
    { clave: 'vigencia', titulo: 'Vigencia' },
    { clave: 'sueldo', titulo: 'Sueldo base', alineacion: 'derecha' },
    { clave: 'periodicidad_etiqueta', titulo: 'Periodicidad' },
    { clave: 'motivo', titulo: 'Motivo', ocultarEnMovil: true },
    { clave: 'registrada_por', titulo: 'Registró', ocultarEnMovil: true },
];

const vigente = computed(
    () => props.compensaciones.find((c) => c.vigente_hasta === null) ?? null,
);

const formulario = useForm({
    sueldo_base: '',
    periodicidad: 'quincenal',
    vigente_desde: '',
    motivo: '',
});
const dialogo = ref(false);

function abrir(): void {
    formulario.reset();
    formulario.clearErrors();
    dialogo.value = true;
}

function guardar(): void {
    formulario.submit(store(props.empleadoId), {
        preserveScroll: true,
        onSuccess: () => {
            dialogo.value = false;
        },
    });
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <Aviso tono="info">
            Registro interno del sueldo base pactado. No es nómina: no calcula
            ISR, cuotas del IMSS ni emite recibos timbrados (CFDI).
        </Aviso>

        <section
            class="rounded-md border bg-surface"
            aria-labelledby="titulo-comp"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
            >
                <h2 id="titulo-comp" class="text-compacto font-medium">
                    Historial de sueldo
                    <span
                        v-if="vigente"
                        class="ml-1 text-xs font-normal text-muted-foreground"
                        >Vigente:
                        {{ formatearCentavos(vigente.sueldo_base_centavos) }}
                        {{ vigente.periodicidad_etiqueta.toLowerCase() }}</span
                    >
                </h2>
                <Button
                    v-if="puedeGestionar"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="h-7"
                    @click="abrir"
                >
                    <Plus />
                    Registrar cambio de sueldo
                </Button>
            </div>
            <DataTable
                :columnas="columnas"
                :filas="compensaciones"
                etiqueta="Historial de sueldo"
            >
                <template #celda-vigencia="{ fila }">
                    <span class="whitespace-nowrap"
                        >{{ fila.vigente_desde }} –
                        {{ fila.vigente_hasta ?? 'vigente' }}</span
                    >
                </template>
                <template #celda-sueldo="{ fila }">
                    {{ formatearCentavos(fila.sueldo_base_centavos) }}
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Wallet"
                        titulo="Sin sueldo registrado"
                    />
                </template>
            </DataTable>
        </section>

        <Dialog v-model:open="dialogo">
            <DialogContent class="gap-5 sm:max-w-md">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base"
                        >Registrar cambio de sueldo</DialogTitle
                    >
                    <DialogDescription class="text-compacto">
                        Se crea un registro nuevo y el sueldo vigente se cierra
                        el día anterior. Los registros previos no se editan.
                    </DialogDescription>
                </DialogHeader>
                <form
                    id="formulario-sueldo"
                    class="grid gap-4 sm:grid-cols-2"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Sueldo base (MXN)"
                        :error="formulario.errors.sueldo_base"
                        ayuda="En pesos, sin separadores de miles."
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.sueldo_base"
                            inputmode="decimal"
                            autocomplete="off"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Periodicidad"
                        :error="formulario.errors.periodicidad"
                        requerido
                    >
                        <select
                            :id="id"
                            v-model="formulario.periodicidad"
                            :class="claseSelect"
                        >
                            <option
                                v-for="opcion in periodicidades"
                                :key="opcion.valor"
                                :value="opcion.valor"
                            >
                                {{ opcion.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Vigente desde"
                        :error="formulario.errors.vigente_desde"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.vigente_desde"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Motivo"
                        :error="formulario.errors.motivo"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.motivo"
                            maxlength="500"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                </form>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="formulario.processing"
                        @click="dialogo = false"
                        >Cancelar</Button
                    >
                    <Button
                        type="submit"
                        form="formulario-sueldo"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        Registrar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
