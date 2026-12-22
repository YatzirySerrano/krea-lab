<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import {
    claseInput,
    claseSeccion,
    claseTituloSeccion,
    tonoEstado,
} from '@/components/finanzas/estados';
import { nuevaClaveIdempotencia } from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { show as documentoShow } from '@/routes/admin/finanzas/documentos';
import { index, store } from '@/routes/admin/finanzas/financiamiento';
import { show as pagoShow } from '@/routes/admin/finanzas/pagos';
import type { ColumnaTabla, OpcionSelector } from '@/types';
import type { DocumentoFila, PagoFila } from '@/types/finanzas';

const props = defineProps<{
    prestamos: DocumentoFila[];
    movimientosCapital: PagoFila[];
    cuentas: OpcionSelector[];
    metodos: OpcionSelector[];
    puedeRegistrar: boolean;
    hoy: string;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Préstamos y capital', href: index() }] },
});

const tipos: OpcionSelector[] = [
    { valor: 'prestamo', etiqueta: 'Préstamo recibido' },
    { valor: 'aportacion', etiqueta: 'Aportación de capital' },
    { valor: 'retiro', etiqueta: 'Retiro de capital' },
];

const columnasPrestamos: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Préstamo' },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'vencimiento', titulo: 'Vence', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'total_centavos', titulo: 'Principal', alineacion: 'derecha' },
    { clave: 'saldo_centavos', titulo: 'Saldo', alineacion: 'derecha' },
];

const columnasCapital: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'tipo_etiqueta', titulo: 'Tipo' },
    { clave: 'cuenta', titulo: 'Cuenta', ocultarEnMovil: true },
    { clave: 'monto_centavos', titulo: 'Monto', alineacion: 'derecha' },
];

const dialogo = ref(false);
const formulario = useForm({
    tipo: 'prestamo',
    cuenta_financiera_id: '',
    metodo: '',
    monto: '',
    fecha: '',
    concepto: '',
    fecha_vencimiento: '',
    referencia: '',
    clave_idempotencia: '',
});

function abrir(): void {
    formulario.reset();
    formulario.clearErrors();
    formulario.fecha = props.hoy;
    formulario.clave_idempotencia = nuevaClaveIdempotencia();
    dialogo.value = true;
}

function guardar(): void {
    formulario.submit(store(), {
        preserveScroll: true,
        onSuccess: () => (dialogo.value = false),
    });
}
</script>

<template>
    <Head title="Préstamos y capital" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Préstamos y capital"
            descripcion="Financiamiento: no es ingreso ni gasto. Los intereses de un préstamo se registran como gasto financiero; el abono a principal reduce la deuda."
        >
            <template v-if="puedeRegistrar" #acciones>
                <Button type="button" size="sm" @click="abrir"
                    ><Plus />Registrar</Button
                >
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <section :class="claseSeccion" aria-labelledby="seccion-prestamos">
                <h2 id="seccion-prestamos" :class="claseTituloSeccion">
                    Préstamos recibidos
                </h2>
                <DataTable
                    :columnas="columnasPrestamos"
                    :filas="prestamos"
                    etiqueta="Préstamos"
                    titulo-vacio="Sin préstamos"
                    descripcion-vacia="Los abonos se registran desde el detalle del préstamo."
                >
                    <template #celda-folio="{ fila }">
                        <Link
                            :href="documentoShow(fila.id)"
                            class="font-mono hover:underline"
                            >{{ fila.folio }}</Link
                        >
                        <span class="block text-xs text-muted-foreground">{{
                            fila.concepto
                        }}</span>
                    </template>
                    <template #celda-vencimiento="{ fila }">{{
                        fila.vencimiento ?? '—'
                    }}</template>
                    <template #celda-estado="{ fila }"
                        ><IndicadorEstado
                            :etiqueta="fila.estado_etiqueta"
                            :tono="tonoEstado(fila.estado)"
                    /></template>
                    <template #celda-total_centavos="{ fila }">{{
                        formatearCentavos(fila.total_centavos)
                    }}</template>
                    <template #celda-saldo_centavos="{ fila }">{{
                        formatearCentavos(fila.saldo_centavos)
                    }}</template>
                </DataTable>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-capital">
                <h2 id="seccion-capital" :class="claseTituloSeccion">
                    Aportaciones y retiros de capital
                </h2>
                <DataTable
                    :columnas="columnasCapital"
                    :filas="movimientosCapital"
                    etiqueta="Movimientos de capital"
                    titulo-vacio="Sin movimientos de capital"
                >
                    <template #celda-folio="{ fila }">
                        <Link
                            :href="pagoShow(fila.id)"
                            class="font-mono hover:underline"
                            >{{ fila.folio }}</Link
                        >
                    </template>
                    <template #celda-monto_centavos="{ fila }"
                        >{{ fila.direccion === 'salida' ? '−' : ''
                        }}{{ formatearCentavos(fila.monto_centavos) }}</template
                    >
                </DataTable>
            </section>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogo"
            titulo="Registrar financiamiento"
            texto-confirmar="Registrar"
            :procesando="formulario.processing"
            @confirmar="guardar"
        >
            <div class="grid gap-3 sm:grid-cols-2">
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Tipo"
                    :error="formulario.errors.tipo"
                    requerido
                    class="sm:col-span-2"
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.tipo"
                        :opciones="tipos"
                        etiqueta="Tipo"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Cuenta"
                    :error="formulario.errors.cuenta_financiera_id"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.cuenta_financiera_id"
                        :opciones="cuentas"
                        etiqueta="Cuenta"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Método"
                    :error="formulario.errors.metodo"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.metodo"
                        :opciones="metodos"
                        etiqueta="Método"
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
                <template v-if="formulario.tipo === 'prestamo'">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Concepto (acreedor)"
                        :error="formulario.errors.concepto"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.concepto"
                            maxlength="200"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Vencimiento"
                        :error="formulario.errors.fecha_vencimiento"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha_vencimiento"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                </template>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Referencia"
                    :error="formulario.errors.referencia"
                    opcional
                    class="sm:col-span-2"
                >
                    <Input
                        :id="id"
                        v-model="formulario.referencia"
                        maxlength="120"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="claseInput"
                    />
                </CampoFormulario>
            </div>
        </DialogoConfirmacion>
    </div>
</template>
