<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ArrowLeftRight } from '@lucide/vue';
import { ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import DialogoMotivo from '@/components/finanzas/DialogoMotivo.vue';
import { claseInput, tonoEstado } from '@/components/finanzas/estados';
import { nuevaClaveIdempotencia } from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cancelar, index, store } from '@/routes/admin/finanzas/transferencias';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';

type TransferenciaFila = {
    id: number;
    folio: string;
    fecha: string | null;
    origen: string;
    destino: string;
    monto_centavos: number;
    motivo: string | null;
    estado: string;
    estado_etiqueta: string;
    es_reversa: boolean;
    puede_cancelar: boolean;
};

const props = defineProps<{
    transferencias: Paginador<TransferenciaFila>;
    cuentas: OpcionSelector[];
    puedeRegistrar: boolean;
    hoy: string;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Transferencias', href: index() }] },
});

const columnas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'origen', titulo: 'De' },
    { clave: 'destino', titulo: 'A' },
    { clave: 'estado', titulo: 'Estado', ocultarEnMovil: true },
    { clave: 'monto_centavos', titulo: 'Monto', alineacion: 'derecha' },
    { clave: 'acciones', titulo: '', alineacion: 'derecha' },
];

const dialogoNueva = ref(false);
const formulario = useForm({
    cuenta_origen_id: '',
    cuenta_destino_id: '',
    monto: '',
    fecha: '',
    motivo: '',
    clave_idempotencia: '',
});

function abrirNueva(): void {
    formulario.reset();
    formulario.clearErrors();
    formulario.fecha = props.hoy;
    formulario.clave_idempotencia = nuevaClaveIdempotencia();
    dialogoNueva.value = true;
}

function guardar(): void {
    formulario.submit(store(), {
        preserveScroll: true,
        onSuccess: () => (dialogoNueva.value = false),
    });
}

const dialogoCancelar = ref(false);
const aCancelar = ref<TransferenciaFila | null>(null);

function abrirCancelar(fila: TransferenciaFila): void {
    aCancelar.value = fila;
    dialogoCancelar.value = true;
}
</script>

<template>
    <Head title="Transferencias" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Transferencias entre cuentas"
            descripcion="Mover dinero entre cuentas propias no es ingreso ni gasto: el saldo total no cambia."
        >
            <template v-if="puedeRegistrar" #acciones>
                <Button type="button" size="sm" @click="abrirNueva"
                    ><ArrowLeftRight />Nueva transferencia</Button
                >
            </template>
        </PageHeader>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="transferencias.data"
                etiqueta="Transferencias"
            >
                <template #celda-folio="{ fila }">
                    <span class="font-mono">{{ fila.folio }}</span>
                    <span
                        v-if="fila.motivo"
                        class="block text-xs text-muted-foreground"
                        >{{ fila.motivo }}</span
                    >
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="
                            fila.es_reversa ? 'Reversa' : fila.estado_etiqueta
                        "
                        :tono="tonoEstado(fila.estado)"
                    />
                </template>
                <template #celda-monto_centavos="{ fila }">{{
                    formatearCentavos(fila.monto_centavos)
                }}</template>
                <template #celda-acciones="{ fila }">
                    <Button
                        v-if="fila.puede_cancelar"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-7 text-danger-foreground"
                        @click="abrirCancelar(fila)"
                        >Cancelar</Button
                    >
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="ArrowLeftRight"
                        titulo="Sin transferencias"
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="transferencias" />
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoNueva"
            titulo="Nueva transferencia"
            texto-confirmar="Registrar"
            :procesando="formulario.processing"
            @confirmar="guardar"
        >
            <div class="grid gap-3 sm:grid-cols-2">
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Cuenta de origen"
                    :error="formulario.errors.cuenta_origen_id"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.cuenta_origen_id"
                        :opciones="cuentas"
                        etiqueta="Cuenta de origen"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Cuenta de destino"
                    :error="formulario.errors.cuenta_destino_id"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.cuenta_destino_id"
                        :opciones="cuentas"
                        etiqueta="Cuenta de destino"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Monto (MXN)"
                    :error="formulario.errors.monto"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.monto"
                        inputmode="decimal"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="[claseInput, 'text-right tabular-nums']"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Fecha"
                    :error="formulario.errors.fecha"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.fecha"
                        type="date"
                        :max="hoy"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="claseInput"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Motivo"
                    :error="formulario.errors.motivo"
                    opcional
                    class="sm:col-span-2"
                >
                    <Input
                        :id="id"
                        v-model="formulario.motivo"
                        maxlength="300"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="claseInput"
                    />
                </CampoFormulario>
            </div>
        </DialogoConfirmacion>

        <DialogoMotivo
            v-if="aCancelar"
            v-model:open="dialogoCancelar"
            :ruta="cancelar(aCancelar.id)"
            :titulo="`¿Cancelar la transferencia ${aCancelar.folio}?`"
            descripcion="Se registra la transferencia inversa; la original no se borra."
            texto-confirmar="Cancelar transferencia"
        />
    </div>
</template>
