<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Banknote } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import DataTable from '@/components/admin/DataTable.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import DialogoMotivo from '@/components/finanzas/DialogoMotivo.vue';
import DialogoPago from '@/components/finanzas/DialogoPago.vue';
import {
    claseSeccion,
    claseTituloSeccion,
    tonoEstado,
} from '@/components/finanzas/estados';
import { Button } from '@/components/ui/button';
import {
    cancelar,
    index,
    pagar,
    show,
} from '@/routes/admin/finanzas/documentos';
import { show as pagoShow } from '@/routes/admin/finanzas/pagos';
import type { BreadcrumbItem, ColumnaTabla, OpcionSelector } from '@/types';
import type { DocumentoFila } from '@/types/finanzas';

const props = defineProps<{
    documento: DocumentoFila & {
        subtotal_centavos: number;
        impuesto_centavos: number;
        referencia_externa: string | null;
        origen_tipo: string | null;
        origen_id: number | null;
        motivo_cancelacion: string | null;
        revierte_a_id: number | null;
    };
    aplicaciones: {
        id: number;
        pago_id: number;
        pago: string;
        cuenta: string;
        fecha: string | null;
        monto_centavos: number;
    }[];
    permisos: { pagar: boolean; cobrar: boolean; cancelar: boolean };
    opciones: {
        cuentas: OpcionSelector[];
        metodos: OpcionSelector[];
        hoy: string;
    };
}>();

defineOptions({
    layout: (p: {
        documento: { id: number; folio: string; naturaleza: string };
    }) => ({
        breadcrumbs: [
            {
                title: 'Cuentas por cobrar y por pagar',
                href: index({ query: { naturaleza: p.documento.naturaleza } }),
            },
            { title: p.documento.folio, href: show(p.documento.id) },
        ] satisfies BreadcrumbItem[],
    }),
});

const columnas: ColumnaTabla[] = [
    { clave: 'pago', titulo: 'Pago' },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'cuenta', titulo: 'Cuenta', ocultarEnMovil: true },
    { clave: 'monto_centavos', titulo: 'Monto', alineacion: 'derecha' },
];

const dialogoPago = ref(false);
const dialogoCancelar = ref(false);
const esCobro = computed(() => props.documento.naturaleza === 'por_cobrar');
const saldoSugerido = computed(() => {
    const saldo = Math.max(props.documento.saldo_centavos, 0);

    return `${Math.trunc(saldo / 100)}.${String(saldo % 100).padStart(2, '0')}`;
});
</script>

<template>
    <Head :title="`Documento ${documento.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="`${documento.concepto}`"
            :descripcion="`${documento.folio} · ${documento.categoria}`"
        >
            <template #default>
                <IndicadorEstado
                    :etiqueta="documento.estado_etiqueta"
                    :tono="tonoEstado(documento.estado)"
                />
            </template>
            <template #acciones>
                <Button
                    v-if="permisos.cancelar"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                    @click="dialogoCancelar = true"
                >
                    Cancelar documento
                </Button>
                <Button
                    v-if="permisos.pagar || permisos.cobrar"
                    type="button"
                    size="sm"
                    @click="dialogoPago = true"
                >
                    <Banknote />
                    {{
                        esCobro
                            ? 'Registrar cobro'
                            : documento.naturaleza === 'prestamo'
                              ? 'Registrar abono'
                              : 'Registrar pago'
                    }}
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso
                v-if="documento.estado === 'cancelado'"
                tono="peligro"
                titulo="Documento cancelado"
                >{{
                    documento.motivo_cancelacion ?? 'Cancelado con reversa.'
                }}</Aviso
            >
            <Aviso v-if="documento.revierte_a_id" tono="info">
                Reversa de
                <Link :href="show(documento.revierte_a_id)" class="underline"
                    >otro documento</Link
                >.
            </Aviso>

            <section :class="claseSeccion" aria-labelledby="seccion-datos">
                <h2 id="seccion-datos" :class="claseTituloSeccion">Datos</h2>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-6"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Contraparte
                        </dt>
                        <dd>{{ documento.contraparte ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Fecha</dt>
                        <dd>{{ documento.fecha }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Vence</dt>
                        <dd>{{ documento.vencimiento ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Subtotal</dt>
                        <dd data-numerico>
                            {{ formatearCentavos(documento.subtotal_centavos) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Impuestos</dt>
                        <dd data-numerico>
                            {{ formatearCentavos(documento.impuesto_centavos) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Total</dt>
                        <dd data-numerico>
                            {{ formatearCentavos(documento.total_centavos) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Saldo</dt>
                        <dd data-numerico class="font-medium">
                            {{ formatearCentavos(documento.saldo_centavos) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Referencia
                        </dt>
                        <dd>{{ documento.referencia_externa ?? '—' }}</dd>
                    </div>
                </dl>
            </section>

            <section
                :class="claseSeccion"
                aria-labelledby="seccion-aplicaciones"
            >
                <h2 id="seccion-aplicaciones" :class="claseTituloSeccion">
                    Pagos aplicados
                </h2>
                <DataTable
                    :columnas="columnas"
                    :filas="aplicaciones"
                    etiqueta="Pagos aplicados"
                    titulo-vacio="Sin pagos aplicados"
                >
                    <template #celda-pago="{ fila }">
                        <Link
                            :href="pagoShow(fila.pago_id)"
                            class="font-mono hover:underline"
                            >{{ fila.pago }}</Link
                        >
                    </template>
                    <template #celda-monto_centavos="{ fila }">{{
                        formatearCentavos(fila.monto_centavos)
                    }}</template>
                </DataTable>
            </section>
        </div>

        <DialogoPago
            v-model:open="dialogoPago"
            :ruta="pagar(documento.id)"
            :titulo="esCobro ? 'Registrar cobro' : 'Registrar pago'"
            descripcion="El monto no puede exceder el saldo; en cobros, el excedente queda como saldo a favor."
            :cuentas="opciones.cuentas"
            :metodos="opciones.metodos"
            :monto-sugerido="saldoSugerido"
            :hoy="opciones.hoy"
        />

        <DialogoMotivo
            v-model:open="dialogoCancelar"
            :ruta="cancelar(documento.id)"
            titulo="¿Cancelar el documento?"
            descripcion="Solo se pueden cancelar documentos sin pagos aplicados. Se registra una reversa; el original no se borra."
            texto-confirmar="Cancelar documento"
        />
    </div>
</template>
