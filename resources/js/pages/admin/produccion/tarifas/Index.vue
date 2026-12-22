<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { History, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { formatearCostoUnitario } from '@/components/inventario/formato';
import {
    claseInput,
    formatearPorcentaje,
} from '@/components/maquinaria/presentacion';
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
import { index, store } from '@/routes/admin/produccion/tarifas';
import type { ColumnaTabla } from '@/types';
import type { TarifaClave, TarifaRegistro } from '@/types/produccion';

const props = defineProps<{
    tarifas: TarifaClave[];
    puedeEditar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Tarifas de costeo', href: index() }],
    },
});

/** Unidad mostrada: los montos se guardan en centavos y se presentan en pesos. */
function unidadVisible(tarifa: TarifaClave): string {
    if (tarifa.es_porcentaje) {
        return '%';
    }

    return tarifa.unidad.replace(/^centavos\s*/, 'pesos ').trim();
}

function formatearValor(
    tarifa: TarifaClave,
    registro: TarifaRegistro | null,
): string {
    if (!registro) {
        return 'Sin definir';
    }

    return tarifa.es_porcentaje
        ? formatearPorcentaje(registro.valor)
        : formatearCostoUnitario(registro.valor);
}

const columnas = computed<ColumnaTabla[]>(() => [
    { clave: 'etiqueta', titulo: 'Tarifa' },
    { clave: 'vigente', titulo: 'Valor vigente', alineacion: 'derecha' },
    { clave: 'programada', titulo: 'Programada', ocultarEnMovil: true },
    { clave: 'acciones', titulo: 'Acciones', alineacion: 'derecha' },
]);

/* Nueva vigencia */

const tarifaEditada = ref<TarifaClave | null>(null);
const dialogoRegistro = computed({
    get: () => tarifaEditada.value !== null,
    set: (abierto: boolean) => {
        if (!abierto) {
            tarifaEditada.value = null;
        }
    },
});

const formulario = useForm({
    clave: '',
    valor: '',
    vigente_desde: '',
    notas: '',
});

function valorEnCaptura(tarifa: TarifaClave): string {
    const valor = tarifa.vigente?.valor;

    if (valor === undefined) {
        return '';
    }

    const numero = tarifa.es_porcentaje ? Number(valor) : Number(valor) / 100;

    return String(Number(numero.toFixed(6)));
}

function abrirRegistro(tarifa: TarifaClave): void {
    formulario.clearErrors();
    formulario.clave = tarifa.clave;
    formulario.valor = valorEnCaptura(tarifa);
    formulario.vigente_desde = '';
    formulario.notas = '';
    tarifaEditada.value = tarifa;
}

function registrar(): void {
    formulario.submit(store(), {
        preserveScroll: true,
        onSuccess: () => {
            tarifaEditada.value = null;
        },
    });
}

/* Historial */

const tarifaHistorial = ref<TarifaClave | null>(null);
const dialogoHistorial = computed({
    get: () => tarifaHistorial.value !== null,
    set: (abierto: boolean) => {
        if (!abierto) {
            tarifaHistorial.value = null;
        }
    },
});

const columnasHistorial: ColumnaTabla[] = [
    { clave: 'valor', titulo: 'Valor', alineacion: 'derecha' },
    { clave: 'vigencia', titulo: 'Vigencia' },
    { clave: 'registrada_por', titulo: 'Registró', ocultarEnMovil: true },
];
</script>

<template>
    <Head title="Tarifas de costeo" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Tarifas de costeo"
            descripcion="Valores estándar que usa el cálculo de costos. Cada cambio crea una vigencia nueva; el historial no se edita ni se borra."
        />

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="props.tarifas"
                :clave-fila="(fila) => fila.clave"
                etiqueta="Tarifas de costeo"
            >
                <template #celda-etiqueta="{ fila }">
                    <div class="min-w-0">
                        <span class="block font-medium">{{
                            fila.etiqueta
                        }}</span>
                        <span class="block text-xs text-muted-foreground">{{
                            fila.descripcion
                        }}</span>
                    </div>
                </template>
                <template #celda-vigente="{ fila }">
                    <div class="min-w-0">
                        <span
                            class="block tabular-nums"
                            :class="
                                fila.vigente
                                    ? 'font-medium'
                                    : 'text-muted-foreground'
                            "
                            >{{ formatearValor(fila, fila.vigente) }}</span
                        >
                        <span class="block text-xs text-muted-foreground">{{
                            fila.vigente
                                ? `${unidadVisible(fila)} · desde ${fila.vigente.vigente_desde}`
                                : unidadVisible(fila)
                        }}</span>
                    </div>
                </template>
                <template #celda-programada="{ fila }">
                    <div v-if="fila.programada" class="min-w-0">
                        <span class="block tabular-nums">{{
                            formatearValor(fila, fila.programada)
                        }}</span>
                        <span class="block text-xs text-muted-foreground"
                            >Desde {{ fila.programada.vigente_desde }}</span
                        >
                    </div>
                    <span v-else class="text-muted-foreground">—</span>
                </template>
                <template #celda-acciones="{ fila }">
                    <div class="flex justify-end gap-1.5">
                        <Button
                            v-if="fila.historial.length > 0"
                            size="sm"
                            variant="ghost"
                            :aria-label="`Historial de ${fila.etiqueta}`"
                            @click="tarifaHistorial = fila"
                        >
                            <History />
                            Historial
                        </Button>
                        <Button
                            v-if="puedeEditar"
                            size="sm"
                            variant="outline"
                            :aria-label="`Registrar valor de ${fila.etiqueta}`"
                            @click="abrirRegistro(fila)"
                        >
                            <Plus />
                            Nuevo valor
                        </Button>
                    </div>
                </template>
            </DataTable>
        </div>

        <Dialog v-model:open="dialogoRegistro">
            <DialogContent class="sm:max-w-md">
                <form
                    class="flex flex-col gap-5"
                    novalidate
                    @submit.prevent="registrar"
                >
                    <DialogHeader>
                        <DialogTitle class="text-base">{{
                            tarifaEditada?.etiqueta
                        }}</DialogTitle>
                        <DialogDescription class="text-compacto">
                            El valor anterior se conserva en el historial y deja
                            de aplicar cuando inicia la nueva vigencia.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="flex flex-col gap-4">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            :etiqueta="
                                tarifaEditada?.es_porcentaje
                                    ? 'Valor (%)'
                                    : `Valor (${tarifaEditada ? unidadVisible(tarifaEditada) : 'pesos'})`
                            "
                            requerido
                            :error="
                                formulario.errors.valor ??
                                formulario.errors.clave
                            "
                        >
                            <Input
                                :id="id"
                                v-model="formulario.valor"
                                :class="claseInput"
                                inputmode="decimal"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Vigente desde"
                            opcional
                            ayuda="Vacío: aplica de inmediato. Con fecha, desde el inicio de ese día."
                            :error="formulario.errors.vigente_desde"
                        >
                            <Input
                                :id="id"
                                v-model="formulario.vigente_desde"
                                type="date"
                                :class="claseInput"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>

                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Notas"
                            opcional
                            :error="formulario.errors.notas"
                        >
                            <Input
                                :id="id"
                                v-model="formulario.notas"
                                :class="claseInput"
                                maxlength="500"
                                :aria-invalid="invalido"
                                :aria-describedby="describedBy"
                            />
                        </CampoFormulario>
                    </div>

                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="formulario.processing"
                            @click="tarifaEditada = null"
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="formulario.processing"
                        >
                            <Spinner v-if="formulario.processing" />
                            Registrar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="dialogoHistorial">
            <DialogContent class="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle class="text-base"
                        >Historial ·
                        {{ tarifaHistorial?.etiqueta }}</DialogTitle
                    >
                    <DialogDescription class="text-compacto">
                        Vigencias registradas, de la más reciente a la más
                        antigua.
                    </DialogDescription>
                </DialogHeader>
                <DataTable
                    v-if="tarifaHistorial"
                    :columnas="columnasHistorial"
                    :filas="tarifaHistorial.historial"
                    etiqueta="Historial de la tarifa"
                    altura-maxima="24rem"
                >
                    <template #celda-valor="{ fila }">
                        <span class="tabular-nums">{{
                            formatearValor(tarifaHistorial, fila)
                        }}</span>
                    </template>
                    <template #celda-vigencia="{ fila }">
                        <div class="min-w-0">
                            <span class="block"
                                >{{ fila.vigente_desde }} →
                                {{ fila.vigente_hasta ?? 'sin fin' }}</span
                            >
                            <span
                                v-if="fila.notas"
                                class="block text-xs text-muted-foreground"
                                >{{ fila.notas }}</span
                            >
                        </div>
                    </template>
                    <template #celda-registrada_por="{ fila }">
                        {{ fila.registrada_por ?? '—' }}
                    </template>
                </DataTable>
            </DialogContent>
        </Dialog>
    </div>
</template>
