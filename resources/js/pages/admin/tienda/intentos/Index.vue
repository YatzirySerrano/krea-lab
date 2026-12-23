<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CreditCard } from '@lucide/vue';
import { computed, ref } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { claseInput } from '@/components/finanzas/estados';
import { nuevaClaveIdempotencia } from '@/components/inventario/formato';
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
import { show as pedidoShow } from '@/routes/admin/comercial/pedidos';
import { index, reembolsar } from '@/routes/admin/tienda/intentos';
import { completar as completarReembolso } from '@/routes/admin/tienda/intentos/reembolsos';
import type {
    ColumnaTabla,
    OpcionSelector,
    Paginador,
    TonoSemantico,
} from '@/types';

type IntentoFila = {
    id: number;
    pedido_id: number;
    folio: string;
    pasarela: string;
    metodo: string;
    estado: string;
    estado_etiqueta: string;
    monto_centavos: number;
    orden: string;
    cargo: string | null;
    codigo_error: string | null;
    creado: string | null;
    confirmado: string | null;
    pago_folio: string | null;
    reembolsable: boolean;
    reembolso_pendiente: {
        id: number;
        monto_centavos: number;
        confirmado_en_pasarela: boolean;
    } | null;
    notas_credito: OpcionSelector[];
};

const props = defineProps<{
    intentos: Paginador<IntentoFila>;
    filtros: { buscar: string; estado: string };
    estados: OpcionSelector[];
    motivos: OpcionSelector[];
    puedeReembolsar: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Pagos en línea', href: index() }] },
});

const hayFiltros = computed(() =>
    Object.values(props.filtros).some((v) => v !== ''),
);
const columnas: ColumnaTabla[] = [
    { clave: 'creado', titulo: 'Fecha' },
    { clave: 'folio', titulo: 'Pedido' },
    { clave: 'metodo', titulo: 'Método', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'cargo', titulo: 'Cargo', ocultarEnMovil: true },
    { clave: 'monto_centavos', titulo: 'Monto', alineacion: 'derecha' },
    { clave: 'acciones', titulo: '', alineacion: 'derecha' },
];
const tonos: Record<string, TonoSemantico> = {
    completado: 'exito',
    pendiente: 'advertencia',
    requiere_autenticacion: 'advertencia',
    fallido: 'peligro',
    cancelado: 'neutro',
    expirado: 'neutro',
};

const seleccionado = ref<IntentoFila | null>(null);
const form = useForm({
    monto: '',
    motivo: '',
    descripcion: '',
    nota_credito_id: '',
    clave_idempotencia: '',
});
const completando = ref<number | null>(null);
const erroresGenerales = computed(() => {
    const errores = form.errors as Record<string, string | undefined>;

    return ['intento', 'monto', 'pago', 'reembolso', 'cuenta_financiera_id']
        .map((clave) => errores[clave])
        .filter((mensaje): mensaje is string => Boolean(mensaje));
});

function abrir(fila: IntentoFila): void {
    seleccionado.value = fila;
    form.defaults({
        monto: `${Math.trunc(fila.monto_centavos / 100)}.${String(fila.monto_centavos % 100).padStart(2, '0')}`,
        motivo: '',
        descripcion: '',
        nota_credito_id: '',
        clave_idempotencia: nuevaClaveIdempotencia(),
    });
    form.reset();
    form.clearErrors();
}

function centavos(texto: string): number | null {
    const m = /^(\d{1,10})(?:\.(\d{1,2}))?$/.exec(
        texto.trim().replace(/[$,\s]/g, ''),
    );

    return m ? Number(m[1]) * 100 + Number((m[2] ?? '').padEnd(2, '0')) : null;
}

function guardar(): void {
    if (!seleccionado.value) {
        return;
    }

    form.transform((d) => ({
        monto_centavos: centavos(d.monto),
        motivo: d.motivo,
        descripcion: d.descripcion,
        nota_credito_id:
            d.nota_credito_id === '' ? null : Number(d.nota_credito_id),
        clave_idempotencia: d.clave_idempotencia,
    })).submit(reembolsar(seleccionado.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            seleccionado.value = null;
        },
    });
}

function completar(fila: IntentoFila): void {
    completando.value = fila.id;
    router.post(
        completarReembolso.url(fila.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                completando.value = null;
            },
        },
    );
}
</script>

<template>
    <Head title="Pagos en línea" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Pagos en línea"
            descripcion="Intentos de cobro con la pasarela. Un pago se confirma solo al consultar el cargo."
        />

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por folio, orden o cargo"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.estado"
                    :opciones="estados"
                    etiqueta="Filtrar por estado"
                    texto-todos="Todos los estados"
                    @update:model-value="(estado) => aplicar({ estado })"
                />
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="intentos.data"
                etiqueta="Intentos de pago"
            >
                <template #celda-folio="{ fila }">
                    <Link
                        :href="pedidoShow(fila.pedido_id)"
                        class="font-mono font-medium hover:underline"
                        >{{ fila.folio }}</Link
                    >
                    <span
                        v-if="fila.pasarela === 'simulador'"
                        class="ml-2 text-muted-foreground"
                        >(simulado)</span
                    >
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="tonos[fila.estado] ?? 'neutro'"
                    />
                    <span
                        v-if="fila.codigo_error"
                        class="ml-2 font-mono text-muted-foreground"
                        >{{ fila.codigo_error }}</span
                    >
                </template>
                <template #celda-cargo="{ fila }"
                    ><span class="font-mono">{{
                        fila.cargo ?? '—'
                    }}</span></template
                >
                <template #celda-monto_centavos="{ fila }"
                    ><span data-numerico>{{
                        formatearCentavos(fila.monto_centavos)
                    }}</span></template
                >
                <template #celda-acciones="{ fila }">
                    <Button
                        v-if="puedeReembolsar && fila.reembolso_pendiente"
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="completando === fila.id"
                        :title="
                            fila.reembolso_pendiente.confirmado_en_pasarela
                                ? 'La pasarela aplicó el reembolso; falta su registro.'
                                : 'Reembolso sin respuesta de la pasarela; se consultará el cargo.'
                        "
                        @click="completar(fila)"
                        >Completar reembolso</Button
                    >
                    <Button
                        v-if="puedeReembolsar && fila.reembolsable"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="abrir(fila)"
                        >Reembolsar</Button
                    >
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="CreditCard"
                        :titulo="
                            hayFiltros
                                ? 'Ningún pago coincide con los filtros'
                                : 'Aún no hay pagos en línea'
                        "
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="intentos" />
        </div>

        <Dialog
            :open="seleccionado !== null"
            @update:open="
                (abierto) => {
                    if (!abierto) seleccionado = null;
                }
            "
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Reembolsar en la pasarela</DialogTitle>
                    <DialogDescription>
                        Pedido {{ seleccionado?.folio }} · cobro
                        {{ seleccionado?.pago_folio }}. El reembolso se aplica
                        en Openpay y se registra como pago de salida. Si la
                        venta ya se reconoció, primero emite la nota de crédito
                        y selecciónala.
                    </DialogDescription>
                </DialogHeader>
                <form
                    class="flex flex-col gap-4"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Monto (MXN)"
                        :error="
                            (form.errors as Record<string, string | undefined>)
                                .monto_centavos
                        "
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="form.monto"
                            inputmode="decimal"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Motivo"
                        :error="form.errors.motivo"
                        requerido
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="form.motivo"
                            :opciones="motivos"
                            etiqueta="Motivo"
                            texto-todos="Selecciona…"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-if="(seleccionado?.notas_credito.length ?? 0) > 0"
                        v-slot="{ id }"
                        etiqueta="Nota de crédito"
                        :error="
                            (form.errors as Record<string, string | undefined>)
                                .nota_credito_id
                        "
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="form.nota_credito_id"
                            :opciones="seleccionado?.notas_credito ?? []"
                            etiqueta="Nota de crédito"
                            texto-todos="Sin nota (contra el anticipo)"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Descripción"
                        :error="form.errors.descripcion"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="form.descripcion"
                            maxlength="250"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <p
                        v-for="mensaje in erroresGenerales"
                        :key="mensaje"
                        class="text-compacto text-destructive"
                    >
                        {{ mensaje }}
                    </p>
                    <DialogFooter>
                        <Button
                            type="submit"
                            size="sm"
                            variant="destructive"
                            :disabled="form.processing"
                        >
                            <Spinner v-if="form.processing" />
                            Reembolsar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
