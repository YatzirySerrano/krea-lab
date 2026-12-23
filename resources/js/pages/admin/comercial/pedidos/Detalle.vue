<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Banknote, Check, Pencil, Truck } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import DialogoPago from '@/components/finanzas/DialogoPago.vue';
import {
    claseInput,
    claseSeccion,
    claseTituloSeccion,
    tonoEstado,
} from '@/components/finanzas/estados';
import {
    formatearCantidad,
    nuevaClaveIdempotencia,
} from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { show as clienteShow } from '@/routes/admin/comercial/clientes';
import {
    cancelar as rutaCancelar,
    cobrar as rutaCobrar,
    confirmar as rutaConfirmar,
    edit,
    entregar as rutaEntregar,
    fabricacion as rutaFabricacion,
    index,
    show,
} from '@/routes/admin/comercial/pedidos';
import { show as ventaShow } from '@/routes/admin/comercial/ventas';
import { show as pagoShow } from '@/routes/admin/finanzas/pagos';
import {
    desde_linea,
    show as ordenProduccionShow,
} from '@/routes/admin/produccion/ordenes';
import type {
    BreadcrumbItem,
    ColumnaTabla,
    OpcionSelector,
    TonoSemantico,
} from '@/types';
import type { LineaPedidoDetalle } from '@/types/comercial';
import type { PagoFila } from '@/types/finanzas';

type Pedido = {
    id: number;
    folio: string;
    cliente: { id: number; nombre: string };
    canal: string;
    estado: string;
    estado_etiqueta: string;
    estado_pago: string;
    estado_pago_etiqueta: string;
    estado_fabricacion: string;
    estado_fabricacion_etiqueta: string;
    estado_entrega: string;
    estado_entrega_etiqueta: string;
    importe_bruto_centavos: number;
    descuento_centavos: number;
    subtotal_centavos: number;
    impuesto_centavos: number;
    total_centavos: number;
    notas: string | null;
    notas_internas: string | null;
    creado: string | null;
    confirmado: string | null;
    entregado: string | null;
    motivo_cancelacion: string | null;
};

const props = defineProps<{
    pedido: Pedido;
    lineas: LineaPedidoDetalle[];
    eventos: {
        id: number;
        descripcion: string;
        usuario: string | null;
        fecha: string | null;
    }[];
    pagos: PagoFila[];
    ventas: {
        id: number;
        folio: string;
        fecha: string | null;
        total_centavos: number;
    }[];
    promociones: {
        promocion: string;
        cupon: string | null;
        descuento_centavos: number;
        lineas: number;
        estado: string;
        estado_etiqueta: string;
        estado_cupon: string | null;
    }[];
    saldos: { por_cobrar_centavos: number; saldo_a_favor_centavos: number };
    permisos: {
        editar: boolean;
        confirmar: boolean;
        cancelar: boolean;
        entregar: boolean;
        fabricacion: boolean;
        cobrar: boolean;
        planificar_produccion: boolean;
        ver_costos: boolean;
    };
    opciones: {
        cuentas: OpcionSelector[];
        metodos: OpcionSelector[];
        impuestos: (OpcionSelector & { tasa: string })[];
        almacenes: OpcionSelector[];
        fabricacion: OpcionSelector[];
        hoy: string;
    };
}>();

defineOptions({
    layout: (p: { pedido: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Pedidos', href: index() },
            { title: p.pedido.folio, href: show(p.pedido.id) },
        ] satisfies BreadcrumbItem[],
    }),
});

const columnasLineas = computed<ColumnaTabla[]>(() => [
    { clave: 'descripcion', titulo: 'Concepto' },
    { clave: 'cantidad', titulo: 'Cantidad', alineacion: 'derecha' },
    { clave: 'cantidad_entregada', titulo: 'Entregado', alineacion: 'derecha' },
    {
        clave: 'precio_lista_centavos',
        titulo: 'Precio',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    {
        clave: 'descuento_centavos',
        titulo: 'Descuento',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    ...(props.permisos.ver_costos
        ? [
              {
                  clave: 'costo_unitario_estimado_centavos',
                  titulo: 'Costo estimado',
                  alineacion: 'derecha' as const,
                  ocultarEnMovil: true,
              },
          ]
        : []),
    { clave: 'total_centavos', titulo: 'Total', alineacion: 'derecha' },
    { clave: 'ordenes_produccion', titulo: 'Producción', ocultarEnMovil: true },
]);

const lineaEnProduccion = ref<number | null>(null);

function crearOrdenProduccion(linea: LineaPedidoDetalle): void {
    lineaEnProduccion.value = linea.id;
    router.post(
        desde_linea(linea.id).url,
        {},
        {
            preserveScroll: true,
            onFinish: () => (lineaEnProduccion.value = null),
        },
    );
}

const columnasPromociones: ColumnaTabla[] = [
    { clave: 'promocion', titulo: 'Promoción' },
    { clave: 'cupon', titulo: 'Cupón' },
    {
        clave: 'lineas',
        titulo: 'Líneas',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'estado', titulo: 'Uso' },
    { clave: 'descuento_centavos', titulo: 'Descuento', alineacion: 'derecha' },
];
const tonosUsoPromocion: Record<string, TonoSemantico> = {
    aplicado: 'exito',
    reservado: 'advertencia',
    revertido: 'neutro',
};

const columnasPagos: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Folio' },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'tipo_etiqueta', titulo: 'Tipo' },
    { clave: 'cuenta', titulo: 'Cuenta', ocultarEnMovil: true },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'monto_centavos', titulo: 'Monto', alineacion: 'derecha' },
];

const page = usePage();
const errorAccion = computed(() => {
    const errores = page.props.errors as Record<string, string | undefined>;

    return errores.estado ?? errores.pedido ?? errores.descuento_centavos;
});

const dialogoConfirmar = ref(false);
const confirmando = ref(false);

function confirmarPedido(): void {
    router.visit(rutaConfirmar(props.pedido.id), {
        preserveScroll: true,
        onStart: () => (confirmando.value = true),
        onFinish: () => {
            confirmando.value = false;
            dialogoConfirmar.value = false;
        },
    });
}

const dialogoCancelar = ref(false);
const formularioCancelar = useForm({
    motivo: '',
    cargo: '',
    impuesto_id: '',
    clave_idempotencia: '',
});

function abrirCancelar(): void {
    formularioCancelar.reset();
    formularioCancelar.clearErrors();
    formularioCancelar.clave_idempotencia = nuevaClaveIdempotencia();
    dialogoCancelar.value = true;
}

function cancelarPedido(): void {
    formularioCancelar.submit(rutaCancelar(props.pedido.id), {
        preserveScroll: true,
        onSuccess: () => (dialogoCancelar.value = false),
    });
}

const formularioFabricacion = useForm({ estado_fabricacion: '' });

function cambiarFabricacion(valor: string): void {
    if (valor === '') {
        return;
    }

    formularioFabricacion.estado_fabricacion = valor;
    formularioFabricacion.submit(rutaFabricacion(props.pedido.id), {
        preserveScroll: true,
    });
}

const dialogoEntrega = ref(false);
const formularioEntrega = useForm({
    cantidades: {} as Record<string, string>,
    almacen_id: '',
    fecha_vencimiento: '',
    clave_idempotencia: '',
});

function abrirEntrega(): void {
    formularioEntrega.clearErrors();
    formularioEntrega.cantidades = Object.fromEntries(
        props.lineas
            .filter((l) => Number(l.pendiente) > 0)
            .map((l) => [String(l.id), l.pendiente]),
    );
    formularioEntrega.almacen_id = props.opciones.almacenes[0]?.valor ?? '';
    formularioEntrega.fecha_vencimiento = '';
    formularioEntrega.clave_idempotencia = nuevaClaveIdempotencia();
    dialogoEntrega.value = true;
}

function entregar(): void {
    formularioEntrega.submit(rutaEntregar(props.pedido.id), {
        preserveScroll: true,
        onSuccess: () => (dialogoEntrega.value = false),
    });
}

const lineasPendientes = computed(() =>
    props.lineas.filter((l) => Number(l.pendiente) > 0),
);
const errorEntrega = computed(
    () =>
        Object.entries(
            formularioEntrega.errors as Record<string, string | undefined>,
        ).find(([, v]) => v)?.[1],
);

const dialogoCobro = ref(false);
const montoSugerido = computed(() => {
    const pendiente =
        props.saldos.por_cobrar_centavos > 0
            ? props.saldos.por_cobrar_centavos
            : 0;

    return pendiente === 0
        ? ''
        : `${Math.trunc(pendiente / 100)}.${String(pendiente % 100).padStart(2, '0')}`;
});
</script>

<template>
    <Head :title="`Pedido ${pedido.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="`Pedido ${pedido.folio}`">
            <template #default>
                <div class="flex flex-wrap items-center gap-3">
                    <IndicadorEstado
                        :etiqueta="pedido.estado_etiqueta"
                        :tono="tonoEstado(pedido.estado)"
                    />
                    <IndicadorEstado
                        :etiqueta="`Pago: ${pedido.estado_pago_etiqueta}`"
                        :tono="tonoEstado(pedido.estado_pago)"
                    />
                    <IndicadorEstado
                        :etiqueta="`Entrega: ${pedido.estado_entrega_etiqueta}`"
                        :tono="tonoEstado(pedido.estado_entrega)"
                    />
                    <Link
                        :href="clienteShow(pedido.cliente.id)"
                        class="text-compacto text-muted-foreground hover:underline"
                        >{{ pedido.cliente.nombre }}</Link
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
                    @click="abrirCancelar"
                >
                    Cancelar pedido
                </Button>
                <Button
                    v-if="permisos.editar"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link :href="edit(pedido.id)"><Pencil />Editar</Link>
                </Button>
                <Button
                    v-if="permisos.cobrar"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="dialogoCobro = true"
                >
                    <Banknote />
                    Registrar cobro
                </Button>
                <Button
                    v-if="permisos.confirmar"
                    type="button"
                    size="sm"
                    @click="dialogoConfirmar = true"
                >
                    <Check />
                    Confirmar
                </Button>
                <Button
                    v-if="permisos.entregar && lineasPendientes.length > 0"
                    type="button"
                    size="sm"
                    @click="abrirEntrega"
                >
                    <Truck />
                    Registrar entrega
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso v-if="errorAccion" tono="peligro">{{ errorAccion }}</Aviso>
            <Aviso
                v-if="
                    pedido.estado === 'cancelado' && pedido.motivo_cancelacion
                "
                tono="peligro"
                titulo="Pedido cancelado"
            >
                {{ pedido.motivo_cancelacion }}
            </Aviso>

            <section :class="claseSeccion" aria-labelledby="seccion-datos">
                <h2 id="seccion-datos" :class="claseTituloSeccion">Resumen</h2>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-6"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">Canal</dt>
                        <dd>{{ pedido.canal }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Creado</dt>
                        <dd>{{ pedido.creado ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Confirmado
                        </dt>
                        <dd>{{ pedido.confirmado ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Fabricación
                        </dt>
                        <dd
                            v-if="
                                permisos.fabricacion &&
                                opciones.fabricacion.length > 0
                            "
                        >
                            <SelectorFiltro
                                :model-value="''"
                                :opciones="opciones.fabricacion"
                                etiqueta="Cambiar estado de fabricación"
                                :texto-todos="
                                    pedido.estado_fabricacion_etiqueta
                                "
                                @update:model-value="cambiarFabricacion"
                            />
                        </dd>
                        <dd v-else>{{ pedido.estado_fabricacion_etiqueta }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Por cobrar (ventas)
                        </dt>
                        <dd data-numerico>
                            {{ formatearCentavos(saldos.por_cobrar_centavos) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Anticipos sin aplicar
                        </dt>
                        <dd data-numerico>
                            {{
                                formatearCentavos(saldos.saldo_a_favor_centavos)
                            }}
                        </dd>
                    </div>
                    <div v-if="pedido.notas" class="sm:col-span-3">
                        <dt class="text-xs text-muted-foreground">Notas</dt>
                        <dd class="whitespace-pre-line">{{ pedido.notas }}</dd>
                    </div>
                    <div v-if="pedido.notas_internas" class="sm:col-span-3">
                        <dt class="text-xs text-muted-foreground">
                            Notas internas
                        </dt>
                        <dd class="whitespace-pre-line">
                            {{ pedido.notas_internas }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-lineas">
                <h2 id="seccion-lineas" :class="claseTituloSeccion">Líneas</h2>
                <DataTable
                    :columnas="columnasLineas"
                    :filas="lineas"
                    etiqueta="Líneas del pedido"
                >
                    <template #celda-descripcion="{ fila }">
                        <span>{{ fila.descripcion }}</span>
                        <span class="block text-xs text-muted-foreground">
                            <span v-if="fila.sku" class="font-mono"
                                >{{ fila.sku }} · </span
                            >{{ fila.concepto }}
                        </span>
                    </template>
                    <template #celda-cantidad="{ fila }">{{
                        formatearCantidad(fila.cantidad)
                    }}</template>
                    <template #celda-cantidad_entregada="{ fila }">{{
                        formatearCantidad(fila.cantidad_entregada)
                    }}</template>
                    <template #celda-precio_lista_centavos="{ fila }">{{
                        formatearCentavos(fila.precio_lista_centavos)
                    }}</template>
                    <template #celda-descuento_centavos="{ fila }">{{
                        formatearCentavos(fila.descuento_centavos)
                    }}</template>
                    <template
                        #celda-costo_unitario_estimado_centavos="{ fila }"
                        >{{
                            formatearCentavos(
                                fila.costo_unitario_estimado_centavos,
                            )
                        }}</template
                    >
                    <template #celda-total_centavos="{ fila }">{{
                        formatearCentavos(fila.total_centavos)
                    }}</template>
                    <template #celda-ordenes_produccion="{ fila }">
                        <span
                            v-if="fila.ordenes_produccion.length > 0"
                            class="flex flex-col gap-0.5"
                        >
                            <Link
                                v-for="orden in fila.ordenes_produccion"
                                :key="orden.id"
                                :href="ordenProduccionShow(orden.id)"
                                class="text-compacto underline-offset-2 hover:underline"
                                ><span class="font-mono">{{
                                    orden.folio
                                }}</span>
                                · {{ orden.estado }}</Link
                            >
                        </span>
                        <Button
                            v-else-if="
                                fila.fabricable &&
                                permisos.planificar_produccion
                            "
                            type="button"
                            variant="outline"
                            size="sm"
                            class="h-7"
                            :disabled="lineaEnProduccion === fila.id"
                            @click="crearOrdenProduccion(fila)"
                        >
                            Crear orden
                        </Button>
                        <span v-else class="text-muted-foreground">—</span>
                    </template>
                </DataTable>
                <dl
                    class="flex flex-col items-end gap-1 border-t px-4 py-3 text-compacto"
                    aria-label="Totales del pedido"
                >
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Importe bruto</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{
                                formatearCentavos(pedido.importe_bruto_centavos)
                            }}
                        </dd>
                    </div>
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Descuentos</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(pedido.descuento_centavos) }}
                        </dd>
                    </div>
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Subtotal</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(pedido.subtotal_centavos) }}
                        </dd>
                    </div>
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Impuestos</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(pedido.impuesto_centavos) }}
                        </dd>
                    </div>
                    <div class="flex gap-6 font-medium">
                        <dt>Total</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(pedido.total_centavos) }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section
                v-if="promociones.length > 0"
                :class="claseSeccion"
                aria-labelledby="seccion-promociones"
            >
                <h2 id="seccion-promociones" :class="claseTituloSeccion">
                    Promociones y cupones
                </h2>
                <DataTable
                    :columnas="columnasPromociones"
                    :filas="promociones"
                    etiqueta="Promociones aplicadas al pedido"
                >
                    <template #celda-cupon="{ fila }"
                        ><span v-if="fila.cupon" class="font-mono">{{
                            fila.cupon
                        }}</span
                        ><span v-else class="text-muted-foreground"
                            >—</span
                        ></template
                    >
                    <template #celda-estado="{ fila }">
                        <IndicadorEstado
                            :etiqueta="fila.estado_etiqueta"
                            :tono="tonosUsoPromocion[fila.estado] ?? 'neutro'"
                        />
                    </template>
                    <template #celda-descuento_centavos="{ fila }"
                        ><span data-numerico
                            >−{{
                                formatearCentavos(fila.descuento_centavos)
                            }}</span
                        ></template
                    >
                </DataTable>
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section :class="claseSeccion" aria-labelledby="seccion-pagos">
                    <h2 id="seccion-pagos" :class="claseTituloSeccion">
                        Cobros y reembolsos
                    </h2>
                    <DataTable
                        :columnas="columnasPagos"
                        :filas="pagos"
                        etiqueta="Pagos del pedido"
                        titulo-vacio="Sin cobros"
                        descripcion-vacia="Un cobro antes de la entrega queda como anticipo (pasivo), no como ingreso."
                    >
                        <template #celda-folio="{ fila }">
                            <Link
                                :href="pagoShow(fila.id)"
                                class="font-mono hover:underline"
                                >{{ fila.folio }}</Link
                            >
                        </template>
                        <template #celda-estado="{ fila }">
                            <IndicadorEstado
                                :etiqueta="fila.estado_etiqueta"
                                :tono="tonoEstado(fila.estado)"
                            />
                        </template>
                        <template #celda-monto_centavos="{ fila }">
                            <span data-numerico
                                >{{ fila.direccion === 'salida' ? '−' : ''
                                }}{{
                                    formatearCentavos(fila.monto_centavos)
                                }}</span
                            >
                        </template>
                    </DataTable>
                </section>

                <section :class="claseSeccion" aria-labelledby="seccion-ventas">
                    <h2 id="seccion-ventas" :class="claseTituloSeccion">
                        Ventas reconocidas
                    </h2>
                    <DataTable
                        :columnas="[
                            { clave: 'folio', titulo: 'Folio' },
                            { clave: 'fecha', titulo: 'Fecha' },
                            {
                                clave: 'total_centavos',
                                titulo: 'Total',
                                alineacion: 'derecha',
                            },
                        ]"
                        :filas="ventas"
                        etiqueta="Ventas del pedido"
                        titulo-vacio="Sin entregas"
                        descripcion-vacia="La venta se reconoce al registrar cada entrega."
                    >
                        <template #celda-folio="{ fila }">
                            <Link
                                :href="ventaShow(fila.id)"
                                class="font-mono hover:underline"
                                >{{ fila.folio }}</Link
                            >
                        </template>
                        <template #celda-total_centavos="{ fila }">{{
                            formatearCentavos(fila.total_centavos)
                        }}</template>
                    </DataTable>
                </section>
            </div>

            <section :class="claseSeccion" aria-labelledby="seccion-eventos">
                <h2 id="seccion-eventos" :class="claseTituloSeccion">
                    Historial
                </h2>
                <ol class="divide-y text-compacto">
                    <li
                        v-for="evento in eventos"
                        :key="evento.id"
                        class="flex flex-wrap justify-between gap-2 px-4 py-2"
                    >
                        <span>{{ evento.descripcion }}</span>
                        <span class="text-xs text-muted-foreground"
                            >{{ evento.usuario ?? 'Sistema' }} ·
                            {{ evento.fecha }}</span
                        >
                    </li>
                    <li
                        v-if="eventos.length === 0"
                        class="px-4 py-3 text-muted-foreground"
                    >
                        Sin eventos.
                    </li>
                </ol>
            </section>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoConfirmar"
            titulo="¿Confirmar el pedido?"
            descripcion="El pedido quedará comprometido y ya no podrá editarse. Aún no es una venta: el ingreso se reconoce al entregar."
            texto-confirmar="Confirmar pedido"
            :procesando="confirmando"
            @confirmar="confirmarPedido"
        />

        <DialogoConfirmacion
            v-model:open="dialogoCancelar"
            titulo="¿Cancelar el pedido?"
            descripcion="Los anticipos quedarán como saldo a favor del cliente hasta que se reembolsen. La cancelación no se puede deshacer."
            texto-confirmar="Cancelar pedido"
            texto-cancelar="Volver"
            tono="peligro"
            :procesando="formularioCancelar.processing"
            @confirmar="cancelarPedido"
        >
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Motivo"
                :error="formularioCancelar.errors.motivo"
                requerido
            >
                <Textarea
                    :id="id"
                    v-model="formularioCancelar.motivo"
                    rows="3"
                    maxlength="500"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    class="md:text-compacto"
                />
            </CampoFormulario>
            <div class="grid gap-3 sm:grid-cols-2">
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Cargo por cancelación (MXN)"
                    :error="formularioCancelar.errors.cargo"
                    ayuda="Se reconoce como venta."
                    opcional
                >
                    <Input
                        :id="id"
                        v-model="formularioCancelar.cargo"
                        inputmode="decimal"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="[claseInput, 'text-right tabular-nums']"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Impuesto del cargo"
                    :error="formularioCancelar.errors.impuesto_id"
                    opcional
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formularioCancelar.impuesto_id"
                        :opciones="opciones.impuestos"
                        etiqueta="Impuesto del cargo"
                        texto-todos="Sin impuesto"
                    />
                </CampoFormulario>
            </div>
        </DialogoConfirmacion>

        <DialogoConfirmacion
            v-model:open="dialogoEntrega"
            titulo="Registrar entrega"
            descripcion="Al entregar se reconoce la venta, se aplica el anticipo y sale el inventario. Puedes entregar parcialmente."
            texto-confirmar="Registrar entrega"
            :procesando="formularioEntrega.processing"
            @confirmar="entregar"
        >
            <ul class="flex flex-col gap-2">
                <li
                    v-for="linea in lineasPendientes"
                    :key="linea.id"
                    class="grid grid-cols-[minmax(0,1fr)_7rem] items-center gap-3"
                >
                    <label :for="`entrega-${linea.id}`" class="text-compacto">
                        {{ linea.descripcion }}
                        <span class="block text-xs text-muted-foreground"
                            >Pendiente
                            {{ formatearCantidad(linea.pendiente) }}</span
                        >
                    </label>
                    <Input
                        :id="`entrega-${linea.id}`"
                        v-model="formularioEntrega.cantidades[String(linea.id)]"
                        inputmode="decimal"
                        :class="[claseInput, 'text-right tabular-nums']"
                    />
                </li>
            </ul>
            <div class="grid gap-3 sm:grid-cols-2">
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Almacén de salida"
                    :error="formularioEntrega.errors.almacen_id"
                    opcional
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formularioEntrega.almacen_id"
                        :opciones="opciones.almacenes"
                        etiqueta="Almacén de salida"
                        texto-todos="Predeterminado"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Vencimiento del saldo"
                    :error="formularioEntrega.errors.fecha_vencimiento"
                    opcional
                >
                    <Input
                        :id="id"
                        v-model="formularioEntrega.fecha_vencimiento"
                        type="date"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="claseInput"
                    />
                </CampoFormulario>
            </div>
            <p v-if="errorEntrega" class="text-xs text-danger-foreground">
                {{ errorEntrega }}
            </p>
        </DialogoConfirmacion>

        <DialogoPago
            v-model:open="dialogoCobro"
            :ruta="rutaCobrar(pedido.id)"
            titulo="Registrar cobro"
            descripcion="Si aún no hay venta, el cobro queda como anticipo y se aplicará al entregar."
            :cuentas="opciones.cuentas"
            :metodos="opciones.metodos"
            :monto-sugerido="montoSugerido"
            :hoy="opciones.hoy"
        />
    </div>
</template>
