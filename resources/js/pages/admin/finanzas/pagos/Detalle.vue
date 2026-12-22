<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Printer, Undo2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import DialogoMotivo from '@/components/finanzas/DialogoMotivo.vue';
import {
    claseInput,
    claseSeccion,
    claseTituloSeccion,
    tonoEstado,
} from '@/components/finanzas/estados';
import { nuevaClaveIdempotencia } from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { show as pedidoShow } from '@/routes/admin/comercial/pedidos';
import { show as documentoShow } from '@/routes/admin/finanzas/documentos';
import {
    cancelar,
    comprobante,
    index,
    reembolsar,
    show,
} from '@/routes/admin/finanzas/pagos';
import type { BreadcrumbItem, ColumnaTabla, OpcionSelector } from '@/types';
import type { PagoFila } from '@/types/finanzas';

const props = defineProps<{
    pago: PagoFila & {
        categoria: string;
        pedido: { id: number; folio: string } | null;
        contraparte: string | null;
        notas: string | null;
        motivo_cancelacion: string | null;
        registrado_por: string | null;
        reversa_id: number | null;
        revierte_a_id: number | null;
    };
    aplicaciones: {
        id: number;
        documento_id: number;
        documento: string;
        concepto: string;
        fecha: string | null;
        monto_centavos: number;
        estado: string;
    }[];
    reembolsos: {
        id: number;
        pago: string;
        pago_id: number;
        motivo: string;
        monto_centavos: number;
        estado: string;
    }[];
    permisos: { cancelar: boolean; reembolsar: boolean };
    opciones: {
        motivos: OpcionSelector[];
        notas: OpcionSelector[];
        cuentas: OpcionSelector[];
        metodos: OpcionSelector[];
    };
}>();

defineOptions({
    layout: (p: { pago: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Pagos', href: index() },
            { title: p.pago.folio, href: show(p.pago.id) },
        ] satisfies BreadcrumbItem[],
    }),
});

const columnasAplicaciones: ColumnaTabla[] = [
    { clave: 'documento', titulo: 'Documento' },
    { clave: 'fecha', titulo: 'Aplicado' },
    { clave: 'monto_centavos', titulo: 'Monto', alineacion: 'derecha' },
];

const dialogoCancelar = ref(false);
const dialogoReembolso = ref(false);
const formularioReembolso = useForm({
    monto: '',
    motivo: '',
    nota_credito_id: '',
    cuenta_financiera_id: '',
    metodo: '',
    descripcion: '',
    clave_idempotencia: '',
});

function abrirReembolso(): void {
    formularioReembolso.reset();
    formularioReembolso.clearErrors();
    formularioReembolso.clave_idempotencia = nuevaClaveIdempotencia();
    dialogoReembolso.value = true;
}

function guardarReembolso(): void {
    formularioReembolso.submit(reembolsar(props.pago.id), {
        preserveScroll: true,
        onSuccess: () => (dialogoReembolso.value = false),
    });
}

const camposReembolso = [
    'monto',
    'motivo',
    'nota_credito_id',
    'cuenta_financiera_id',
    'metodo',
    'descripcion',
];
const errorReembolso = computed(
    () =>
        Object.entries(
            formularioReembolso.errors as Record<string, string | undefined>,
        ).find(([c, v]) => !camposReembolso.includes(c) && v)?.[1],
);
</script>

<template>
    <Head :title="`Pago ${pago.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="`${pago.tipo_etiqueta} ${pago.folio}`">
            <template #default>
                <div class="flex flex-wrap items-center gap-3">
                    <IndicadorEstado
                        :etiqueta="pago.estado_etiqueta"
                        :tono="tonoEstado(pago.estado)"
                    />
                    <span class="text-compacto text-muted-foreground"
                        >{{ pago.fecha }} · {{ pago.cuenta }} ·
                        {{ pago.metodo_etiqueta }}</span
                    >
                </div>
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
                    Cancelar pago
                </Button>
                <Button
                    v-if="permisos.reembolsar"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="abrirReembolso"
                >
                    <Undo2 />
                    Reembolsar
                </Button>
                <Button as-child variant="outline" size="sm">
                    <Link :href="comprobante(pago.id)"
                        ><Printer />Comprobante</Link
                    >
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso
                v-if="pago.estado === 'cancelado'"
                tono="peligro"
                titulo="Pago cancelado"
            >
                {{ pago.motivo_cancelacion ?? 'Cancelado con reversa.' }}
                <Link
                    v-if="pago.reversa_id"
                    :href="show(pago.reversa_id)"
                    class="underline"
                    >Ver reversa</Link
                >
            </Aviso>
            <Aviso v-if="pago.revierte_a_id" tono="info">
                Este registro es la reversa de
                <Link :href="show(pago.revierte_a_id)" class="underline"
                    >otro pago</Link
                >.
            </Aviso>

            <section :class="claseSeccion" aria-labelledby="seccion-datos">
                <h2 id="seccion-datos" :class="claseTituloSeccion">Datos</h2>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-6"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">Monto</dt>
                        <dd data-numerico class="font-medium">
                            {{ pago.direccion === 'salida' ? '−' : ''
                            }}{{ formatearCentavos(pago.monto_centavos) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Sin aplicar
                        </dt>
                        <dd data-numerico>
                            {{
                                formatearCentavos(
                                    pago.saldo_no_aplicado_centavos,
                                )
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Categoría</dt>
                        <dd>{{ pago.categoria }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Contraparte
                        </dt>
                        <dd>{{ pago.contraparte ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Pedido</dt>
                        <dd>
                            <Link
                                v-if="pago.pedido"
                                :href="pedidoShow(pago.pedido.id)"
                                class="font-mono hover:underline"
                                >{{ pago.pedido.folio }}</Link
                            >
                            <span v-else>—</span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Registró</dt>
                        <dd>{{ pago.registrado_por ?? 'Sistema' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Referencia
                        </dt>
                        <dd>{{ pago.referencia ?? '—' }}</dd>
                    </div>
                    <div v-if="pago.notas" class="sm:col-span-3">
                        <dt class="text-xs text-muted-foreground">Notas</dt>
                        <dd class="whitespace-pre-line">{{ pago.notas }}</dd>
                    </div>
                </dl>
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section
                    :class="claseSeccion"
                    aria-labelledby="seccion-aplicaciones"
                >
                    <h2 id="seccion-aplicaciones" :class="claseTituloSeccion">
                        Aplicaciones a documentos
                    </h2>
                    <DataTable
                        :columnas="columnasAplicaciones"
                        :filas="aplicaciones"
                        etiqueta="Aplicaciones"
                        titulo-vacio="Sin aplicar"
                    >
                        <template #celda-documento="{ fila }">
                            <Link
                                :href="documentoShow(fila.documento_id)"
                                class="font-mono hover:underline"
                                >{{ fila.documento }}</Link
                            >
                            <span class="block text-xs text-muted-foreground">{{
                                fila.concepto
                            }}</span>
                        </template>
                        <template #celda-monto_centavos="{ fila }">{{
                            formatearCentavos(fila.monto_centavos)
                        }}</template>
                    </DataTable>
                </section>
                <section
                    :class="claseSeccion"
                    aria-labelledby="seccion-reembolsos"
                >
                    <h2 id="seccion-reembolsos" :class="claseTituloSeccion">
                        Reembolsos
                    </h2>
                    <ul class="divide-y text-compacto">
                        <li
                            v-for="reembolso in reembolsos"
                            :key="reembolso.id"
                            class="flex justify-between gap-2 px-4 py-2"
                        >
                            <Link
                                :href="show(reembolso.pago_id)"
                                class="font-mono hover:underline"
                                >{{ reembolso.pago }}</Link
                            >
                            <span class="text-muted-foreground"
                                >{{ reembolso.motivo }} ·
                                {{ reembolso.estado }}</span
                            >
                            <span data-numerico>{{
                                formatearCentavos(reembolso.monto_centavos)
                            }}</span>
                        </li>
                        <li
                            v-if="reembolsos.length === 0"
                            class="px-4 py-3 text-muted-foreground"
                        >
                            Sin reembolsos.
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        <DialogoMotivo
            v-model:open="dialogoCancelar"
            :ruta="cancelar(pago.id)"
            titulo="¿Cancelar el pago?"
            descripcion="Se registra un movimiento de reversa en la cuenta y se deshacen sus aplicaciones. El pago original no se borra."
            texto-confirmar="Cancelar pago"
        />

        <DialogoConfirmacion
            v-model:open="dialogoReembolso"
            titulo="Reembolsar"
            descripcion="Registra la salida de dinero al cliente. Si la venta ya se reconoció, primero registra la nota de crédito."
            texto-confirmar="Registrar reembolso"
            :procesando="formularioReembolso.processing"
            @confirmar="guardarReembolso"
        >
            <div class="grid gap-3 sm:grid-cols-2">
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Monto (MXN)"
                    :error="formularioReembolso.errors.monto"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formularioReembolso.monto"
                        inputmode="decimal"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="[claseInput, 'text-right tabular-nums']"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Motivo"
                    :error="formularioReembolso.errors.motivo"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formularioReembolso.motivo"
                        :opciones="opciones.motivos"
                        etiqueta="Motivo"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Nota de crédito"
                    :error="formularioReembolso.errors.nota_credito_id"
                    opcional
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formularioReembolso.nota_credito_id"
                        :opciones="opciones.notas"
                        etiqueta="Nota de crédito"
                        texto-todos="Ninguna"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Cuenta de salida"
                    :error="formularioReembolso.errors.cuenta_financiera_id"
                    ayuda="Por omisión, la del pago."
                    opcional
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formularioReembolso.cuenta_financiera_id"
                        :opciones="opciones.cuentas"
                        etiqueta="Cuenta de salida"
                        texto-todos="La del pago"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Método"
                    :error="formularioReembolso.errors.metodo"
                    opcional
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formularioReembolso.metodo"
                        :opciones="opciones.metodos"
                        etiqueta="Método"
                        texto-todos="El del pago"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Descripción"
                    :error="formularioReembolso.errors.descripcion"
                    requerido
                    class="sm:col-span-2"
                >
                    <Textarea
                        :id="id"
                        v-model="formularioReembolso.descripcion"
                        rows="2"
                        maxlength="500"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="md:text-compacto"
                    />
                </CampoFormulario>
            </div>
            <p v-if="errorReembolso" class="text-xs text-danger-foreground">
                {{ errorReembolso }}
            </p>
        </DialogoConfirmacion>
    </div>
</template>
