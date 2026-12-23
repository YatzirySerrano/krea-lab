<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { LockOpen, Wallet } from '@lucide/vue';
import { ref, watch } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { claseInput } from '@/components/finanzas/estados';
import { nuevaClaveIdempotencia } from '@/components/inventario/formato';
import { tonoDiferencia, tonoSesion } from '@/components/puntoVenta/importes';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { index, show, store } from '@/routes/admin/punto-venta/sesiones';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { SesionFila } from '@/types/puntoVenta';

const props = defineProps<{
    sesiones: Paginador<SesionFila>;
    filtros: { estado: string; caja_id: string };
    cajas: OpcionSelector[];
    cajasDisponibles: OpcionSelector[];
    sesionPropia: number | null;
    puedeAbrir: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Sesiones de caja', href: index() }] },
});

const columnas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Sesión' },
    { clave: 'caja', titulo: 'Caja' },
    { clave: 'cajero', titulo: 'Cajero', ocultarEnMovil: true },
    { clave: 'abierta_en', titulo: 'Apertura', ocultarEnMovil: true },
    { clave: 'cerrada_en', titulo: 'Corte', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    {
        clave: 'diferencia_centavos',
        titulo: 'Diferencia',
        alineacion: 'derecha',
    },
];

const filtros = ref({ ...props.filtros });
const estados: OpcionSelector[] = [
    { valor: 'abierta', etiqueta: 'Abierta' },
    { valor: 'cerrada', etiqueta: 'Cerrada' },
];

watch(
    filtros,
    (valor) =>
        router.get(index.url(), valor, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        }),
    { deep: true },
);

const dialogoAbrir = ref(false);
const formulario = useForm({
    caja_id: '',
    fondo: '',
    notas: '',
    clave_idempotencia: '',
});

function abrirDialogo(): void {
    formulario.reset();
    formulario.clearErrors();
    formulario.caja_id = props.cajasDisponibles[0]?.valor ?? '';
    formulario.clave_idempotencia = nuevaClaveIdempotencia();
    dialogoAbrir.value = true;
}

function abrirSesion(): void {
    formulario.submit(store(), {
        preserveScroll: true,
        onSuccess: () => (dialogoAbrir.value = false),
    });
}
</script>

<template>
    <Head title="Sesiones de caja" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Sesiones de caja"
            descripcion="Cada sesión abre con el fondo contado y cierra con el corte. Una sesión cerrada no se reabre."
        >
            <template #acciones>
                <Button
                    v-if="sesionPropia"
                    as-child
                    size="sm"
                    variant="outline"
                >
                    <Link :href="show(sesionPropia)">Mi sesión abierta</Link>
                </Button>
                <Button
                    v-else-if="puedeAbrir && cajasDisponibles.length > 0"
                    type="button"
                    size="sm"
                    @click="abrirDialogo"
                    ><LockOpen />Abrir sesión</Button
                >
            </template>
        </PageHeader>

        <div class="flex flex-wrap gap-2 px-4 py-3 md:px-6">
            <SelectorFiltro
                v-model="filtros.estado"
                :opciones="estados"
                etiqueta="Estado"
            />
            <SelectorFiltro
                v-model="filtros.caja_id"
                :opciones="cajas"
                etiqueta="Caja"
                texto-todos="Todas las cajas"
            />
        </div>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="sesiones.data"
                etiqueta="Sesiones de caja"
            >
                <template #celda-folio="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="font-mono underline-offset-2 hover:underline"
                        >{{ fila.folio }}</Link
                    >
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonoSesion(fila.estado)"
                    />
                </template>
                <template #celda-diferencia_centavos="{ fila }">
                    <IndicadorEstado
                        v-if="fila.diferencia_centavos !== null"
                        :etiqueta="formatearCentavos(fila.diferencia_centavos)"
                        :tono="tonoDiferencia(fila.diferencia_centavos)"
                    />
                    <span v-else class="text-muted-foreground">—</span>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Wallet"
                        titulo="Sin sesiones de caja"
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="sesiones" />
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoAbrir"
            titulo="Abrir sesión de caja"
            descripcion="Cuenta el efectivo del cajón. Si no coincide con el saldo de la cuenta de la caja, explica la diferencia: se registra como sobrante o faltante."
            texto-confirmar="Abrir sesión"
            :procesando="formulario.processing"
            @confirmar="abrirSesion"
        >
            <div class="grid gap-3">
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Caja"
                    :error="formulario.errors.caja_id"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.caja_id"
                        :opciones="cajasDisponibles"
                        etiqueta="Caja"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Fondo contado (MXN)"
                    :error="formulario.errors.fondo"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.fondo"
                        inputmode="decimal"
                        placeholder="0.00"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="[claseInput, 'text-right tabular-nums']"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Notas"
                    :error="formulario.errors.notas"
                    opcional
                >
                    <Textarea
                        :id="id"
                        v-model="formulario.notas"
                        rows="2"
                        maxlength="500"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                    />
                </CampoFormulario>
            </div>
        </DialogoConfirmacion>
    </div>
</template>
