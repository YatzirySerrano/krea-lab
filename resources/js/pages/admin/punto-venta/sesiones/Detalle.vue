<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ArrowDownToLine,
    ArrowUpFromLine,
    Lock,
    ShoppingCart,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { claseInput } from '@/components/finanzas/estados';
import { nuevaClaveIdempotencia } from '@/components/inventario/formato';
import {
    centavosATexto,
    DENOMINACIONES_MXN,
    pesosACentavos,
    tonoDiferencia,
    tonoSesion,
} from '@/components/puntoVenta/importes';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { mostrador } from '@/routes/admin/punto-venta';
import { cerrar, index, show } from '@/routes/admin/punto-venta/sesiones';
import { store as registrarMovimiento } from '@/routes/admin/punto-venta/sesiones/movimientos';
import { show as ticketShow } from '@/routes/admin/punto-venta/tickets';
import type { OpcionSelector } from '@/types';
import type { FilaArqueo } from '@/types/puntoVenta';

type Sesion = {
    id: number;
    folio: string;
    caja: string;
    cuenta: string;
    cajero: string;
    estado: string;
    estado_etiqueta: string;
    abierta: boolean;
    abierta_en: string | null;
    cerrada_en: string | null;
    cerrada_por: string | null;
    notas_apertura: string | null;
    notas_cierre: string | null;
    arqueo: { denominacion_centavos: number; cantidad: number }[] | null;
};

const props = defineProps<{
    sesion: Sesion;
    efectivo: {
        saldo_apertura_centavos: number;
        fondo_inicial_centavos: number;
        cobros_centavos: number;
        reembolsos_centavos: number;
        entradas_centavos: number;
        salidas_centavos: number;
        otros_centavos: number;
        esperado_centavos: number;
        contado_centavos: number | null;
        diferencia_centavos: number | null;
    };
    metodos: {
        metodo: string;
        cobrado_centavos: number;
        reembolsado_centavos: number;
    }[];
    movimientos: {
        id: number;
        fecha: string | null;
        tipo: string;
        tipo_etiqueta: string;
        suma: boolean;
        monto_centavos: number;
        motivo: string;
        cuenta: string | null;
        usuario: string | null;
    }[];
    tickets: {
        id: number;
        folio: string;
        fecha: string | null;
        cliente: string;
        total_centavos: number;
        estado: string;
        estado_etiqueta: string;
        cancelada: boolean;
    }[];
    cuentas: OpcionSelector[];
    permisos: { mover: boolean; cerrar: boolean; vender: boolean };
}>();

defineOptions({
    layout: (p: { sesion: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Sesiones de caja', href: index() },
            { title: p.sesion.folio, href: show(p.sesion.id) },
        ],
    }),
});

const dialogoMovimiento = ref(false);
const movimiento = useForm({
    tipo: 'salida',
    monto: '',
    cuenta_contraparte_id: '',
    motivo: '',
    clave_idempotencia: '',
});

function abrirMovimiento(tipo: 'entrada' | 'salida'): void {
    movimiento.reset();
    movimiento.clearErrors();
    movimiento.tipo = tipo;
    movimiento.clave_idempotencia = nuevaClaveIdempotencia();
    dialogoMovimiento.value = true;
}

function guardarMovimiento(): void {
    movimiento.submit(registrarMovimiento(props.sesion.id), {
        preserveScroll: true,
        onSuccess: () => (dialogoMovimiento.value = false),
    });
}

const dialogoCorte = ref(false);
const usarArqueo = ref(true);
const arqueo = ref<FilaArqueo[]>([]);
const corte = useForm({
    contado: '',
    arqueo: [] as { denominacion_centavos: number; cantidad: number }[],
    notas: '',
    clave_idempotencia: '',
});

const totalArqueo = computed(() =>
    arqueo.value.reduce(
        (suma, fila) =>
            suma +
            fila.denominacion_centavos *
                (/^\d+$/.test(fila.cantidad) ? Number(fila.cantidad) : 0),
        0,
    ),
);
const contadoCorte = computed(() =>
    usarArqueo.value ? totalArqueo.value : pesosACentavos(corte.contado),
);
const diferenciaCorte = computed(() =>
    contadoCorte.value === null
        ? null
        : contadoCorte.value - props.efectivo.esperado_centavos,
);

function abrirCorte(): void {
    corte.reset();
    corte.clearErrors();
    corte.clave_idempotencia = nuevaClaveIdempotencia();
    arqueo.value = DENOMINACIONES_MXN.map((d) => ({
        denominacion_centavos: d,
        cantidad: '',
    }));
    dialogoCorte.value = true;
}

function guardarCorte(): void {
    if (usarArqueo.value) {
        corte.arqueo = arqueo.value
            .filter((f) => /^\d+$/.test(f.cantidad) && Number(f.cantidad) > 0)
            .map((f) => ({
                denominacion_centavos: f.denominacion_centavos,
                cantidad: Number(f.cantidad),
            }));
        corte.contado = centavosATexto(totalArqueo.value);
    } else {
        corte.arqueo = [];
    }

    corte.submit(cerrar(props.sesion.id), {
        preserveScroll: true,
        onSuccess: () => (dialogoCorte.value = false),
    });
}

const erroresCorte = computed(
    () => Object.values(corte.errors).filter(Boolean) as string[],
);
</script>

<template>
    <Head :title="`Sesión ${sesion.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="`Sesión ${sesion.folio}`"
            :descripcion="`${sesion.caja} · ${sesion.cajero} · cuenta ${sesion.cuenta}`"
        >
            <template #acciones>
                <Button
                    v-if="permisos.vender"
                    as-child
                    size="sm"
                    variant="outline"
                >
                    <Link :href="mostrador()"><ShoppingCart />Mostrador</Link>
                </Button>
                <template v-if="permisos.mover">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="abrirMovimiento('entrada')"
                        ><ArrowDownToLine />Entrada</Button
                    >
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="abrirMovimiento('salida')"
                        ><ArrowUpFromLine />Salida</Button
                    >
                </template>
                <Button
                    v-if="permisos.cerrar"
                    type="button"
                    size="sm"
                    @click="abrirCorte"
                    ><Lock />Hacer corte</Button
                >
            </template>
        </PageHeader>

        <div
            class="grid gap-4 px-4 py-4 text-compacto md:px-6 lg:grid-cols-[22rem_minmax(0,1fr)]"
        >
            <section class="space-y-3">
                <div class="flex items-center justify-between">
                    <IndicadorEstado
                        :etiqueta="sesion.estado_etiqueta"
                        :tono="tonoSesion(sesion.estado)"
                    />
                    <span class="text-xs text-muted-foreground">
                        Abierta {{ sesion.abierta_en }}
                        <template v-if="sesion.cerrada_en">
                            · corte {{ sesion.cerrada_en }}</template
                        >
                    </span>
                </div>

                <dl class="space-y-1 rounded-md border p-3">
                    <h2 class="mb-1 text-xs font-medium text-muted-foreground">
                        Efectivo en caja
                    </h2>
                    <div class="flex justify-between">
                        <dt>Saldo al abrir</dt>
                        <dd class="tabular-nums">
                            {{
                                formatearCentavos(
                                    efectivo.saldo_apertura_centavos,
                                )
                            }}
                        </dd>
                    </div>
                    <div
                        v-if="
                            efectivo.fondo_inicial_centavos !==
                            efectivo.saldo_apertura_centavos
                        "
                        class="flex justify-between text-xs text-muted-foreground"
                    >
                        <dt>Fondo contado al abrir</dt>
                        <dd class="tabular-nums">
                            {{
                                formatearCentavos(
                                    efectivo.fondo_inicial_centavos,
                                )
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>+ Cobros en efectivo</dt>
                        <dd class="tabular-nums">
                            {{ formatearCentavos(efectivo.cobros_centavos) }}
                        </dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>− Reembolsos en efectivo</dt>
                        <dd class="tabular-nums">
                            {{
                                formatearCentavos(efectivo.reembolsos_centavos)
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>+ Entradas</dt>
                        <dd class="tabular-nums">
                            {{ formatearCentavos(efectivo.entradas_centavos) }}
                        </dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>− Salidas</dt>
                        <dd class="tabular-nums">
                            {{ formatearCentavos(efectivo.salidas_centavos) }}
                        </dd>
                    </div>
                    <div
                        v-if="efectivo.otros_centavos !== 0"
                        class="flex justify-between"
                    >
                        <dt>± Diferencias y otros movimientos de la cuenta</dt>
                        <dd class="tabular-nums">
                            {{ formatearCentavos(efectivo.otros_centavos) }}
                        </dd>
                    </div>
                    <div class="flex justify-between border-t pt-1 font-medium">
                        <dt>Esperado</dt>
                        <dd class="tabular-nums">
                            {{ formatearCentavos(efectivo.esperado_centavos) }}
                        </dd>
                    </div>
                    <template v-if="efectivo.contado_centavos !== null">
                        <div class="flex justify-between">
                            <dt>Contado</dt>
                            <dd class="tabular-nums">
                                {{
                                    formatearCentavos(efectivo.contado_centavos)
                                }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt>Diferencia</dt>
                            <dd>
                                <IndicadorEstado
                                    :etiqueta="
                                        formatearCentavos(
                                            efectivo.diferencia_centavos ?? 0,
                                        )
                                    "
                                    :tono="
                                        tonoDiferencia(
                                            efectivo.diferencia_centavos,
                                        )
                                    "
                                />
                            </dd>
                        </div>
                    </template>
                </dl>

                <table class="w-full rounded-md border">
                    <caption
                        class="px-3 pt-2 text-left text-xs font-medium text-muted-foreground"
                    >
                        Por forma de pago
                    </caption>
                    <thead class="text-xs text-muted-foreground">
                        <tr>
                            <th class="px-3 py-1 text-left font-normal">
                                Método
                            </th>
                            <th class="px-3 py-1 text-right font-normal">
                                Cobrado
                            </th>
                            <th class="px-3 py-1 text-right font-normal">
                                Reembolsado
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="m in metodos"
                            :key="m.metodo"
                            class="border-t"
                        >
                            <td class="px-3 py-1">{{ m.metodo }}</td>
                            <td class="px-3 py-1 text-right tabular-nums">
                                {{ formatearCentavos(m.cobrado_centavos) }}
                            </td>
                            <td class="px-3 py-1 text-right tabular-nums">
                                {{ formatearCentavos(m.reembolsado_centavos) }}
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div v-if="sesion.arqueo" class="rounded-md border p-3">
                    <h2 class="mb-1 text-xs font-medium text-muted-foreground">
                        Arqueo
                    </h2>
                    <ul class="grid grid-cols-2 gap-x-4 text-xs">
                        <li
                            v-for="f in sesion.arqueo"
                            :key="f.denominacion_centavos"
                            class="flex justify-between"
                        >
                            <span
                                >{{
                                    formatearCentavos(f.denominacion_centavos)
                                }}
                                × {{ f.cantidad }}</span
                            >
                            <span class="tabular-nums">{{
                                formatearCentavos(
                                    f.denominacion_centavos * f.cantidad,
                                )
                            }}</span>
                        </li>
                    </ul>
                </div>
                <p v-if="sesion.notas_apertura" class="text-xs">
                    <span class="text-muted-foreground">Apertura:</span>
                    {{ sesion.notas_apertura }}
                </p>
                <p v-if="sesion.notas_cierre" class="text-xs">
                    <span class="text-muted-foreground"
                        >Corte ({{ sesion.cerrada_por }}):</span
                    >
                    {{ sesion.notas_cierre }}
                </p>
            </section>

            <section class="min-w-0 space-y-4">
                <div>
                    <h2 class="mb-1 text-xs font-medium text-muted-foreground">
                        Movimientos de efectivo
                    </h2>
                    <div class="overflow-x-auto rounded-md border">
                        <table class="w-full">
                            <thead
                                class="bg-muted/40 text-xs text-muted-foreground"
                            >
                                <tr>
                                    <th class="px-3 py-1 text-left font-normal">
                                        Fecha
                                    </th>
                                    <th class="px-3 py-1 text-left font-normal">
                                        Tipo
                                    </th>
                                    <th class="px-3 py-1 text-left font-normal">
                                        Motivo
                                    </th>
                                    <th
                                        class="px-3 py-1 text-right font-normal"
                                    >
                                        Monto
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-if="movimientos.length === 0">
                                    <td
                                        colspan="4"
                                        class="px-3 py-4 text-center text-muted-foreground"
                                    >
                                        Sin movimientos.
                                    </td>
                                </tr>
                                <tr
                                    v-for="m in movimientos"
                                    :key="m.id"
                                    class="border-t"
                                >
                                    <td class="px-3 py-1 whitespace-nowrap">
                                        {{ m.fecha }}
                                    </td>
                                    <td class="px-3 py-1">
                                        {{ m.tipo_etiqueta }}
                                    </td>
                                    <td class="px-3 py-1">
                                        {{ m.motivo }}
                                        <span
                                            class="block text-xs text-muted-foreground"
                                        >
                                            <template v-if="m.cuenta"
                                                >{{
                                                    m.suma ? 'desde' : 'hacia'
                                                }}
                                                {{ m.cuenta }} · </template
                                            >{{ m.usuario }}
                                        </span>
                                    </td>
                                    <td
                                        class="px-3 py-1 text-right tabular-nums"
                                    >
                                        {{ m.suma ? '+' : '−'
                                        }}{{
                                            formatearCentavos(m.monto_centavos)
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div>
                    <h2 class="mb-1 text-xs font-medium text-muted-foreground">
                        Tickets
                    </h2>
                    <div class="overflow-x-auto rounded-md border">
                        <table class="w-full">
                            <thead
                                class="bg-muted/40 text-xs text-muted-foreground"
                            >
                                <tr>
                                    <th class="px-3 py-1 text-left font-normal">
                                        Folio
                                    </th>
                                    <th class="px-3 py-1 text-left font-normal">
                                        Fecha
                                    </th>
                                    <th class="px-3 py-1 text-left font-normal">
                                        Cliente
                                    </th>
                                    <th class="px-3 py-1 text-left font-normal">
                                        Estado
                                    </th>
                                    <th
                                        class="px-3 py-1 text-right font-normal"
                                    >
                                        Total
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-if="tickets.length === 0">
                                    <td
                                        colspan="5"
                                        class="px-3 py-4 text-center text-muted-foreground"
                                    >
                                        Sin ventas.
                                    </td>
                                </tr>
                                <tr
                                    v-for="t in tickets"
                                    :key="t.id"
                                    class="border-t"
                                >
                                    <td class="px-3 py-1">
                                        <Link
                                            :href="ticketShow(t.id)"
                                            class="font-mono underline-offset-2 hover:underline"
                                            >{{ t.folio }}</Link
                                        >
                                    </td>
                                    <td class="px-3 py-1 whitespace-nowrap">
                                        {{ t.fecha }}
                                    </td>
                                    <td class="px-3 py-1">{{ t.cliente }}</td>
                                    <td class="px-3 py-1">
                                        <IndicadorEstado
                                            :etiqueta="t.estado_etiqueta"
                                            :tono="
                                                t.cancelada
                                                    ? 'peligro'
                                                    : 'exito'
                                            "
                                        />
                                    </td>
                                    <td
                                        class="px-3 py-1 text-right tabular-nums"
                                        :class="
                                            t.cancelada
                                                ? 'text-muted-foreground line-through'
                                                : ''
                                        "
                                    >
                                        {{
                                            formatearCentavos(t.total_centavos)
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoMovimiento"
            :titulo="
                movimiento.tipo === 'entrada'
                    ? 'Entrada de efectivo'
                    : 'Salida de efectivo'
            "
            descripcion="Se registra como transferencia entre la cuenta de la caja y la cuenta elegida; no es ingreso ni gasto."
            texto-confirmar="Registrar"
            :procesando="movimiento.processing"
            @confirmar="guardarMovimiento"
        >
            <div class="grid gap-3 sm:grid-cols-2">
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Monto (MXN)"
                    :error="movimiento.errors.monto"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="movimiento.monto"
                        inputmode="decimal"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="[claseInput, 'text-right tabular-nums']"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    :etiqueta="
                        movimiento.tipo === 'entrada'
                            ? 'Desde la cuenta'
                            : 'Hacia la cuenta'
                    "
                    :error="movimiento.errors.cuenta_contraparte_id"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="movimiento.cuenta_contraparte_id"
                        :opciones="cuentas"
                        etiqueta="Cuenta"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Motivo"
                    :error="movimiento.errors.motivo"
                    requerido
                    class="sm:col-span-2"
                >
                    <Input
                        :id="id"
                        v-model="movimiento.motivo"
                        maxlength="300"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="claseInput"
                    />
                </CampoFormulario>
            </div>
        </DialogoConfirmacion>

        <DialogoConfirmacion
            v-model:open="dialogoCorte"
            titulo="Corte de caja"
            descripcion="Al confirmar, la sesión queda cerrada y no se puede reabrir. Una diferencia se registra como faltante (gasto) o sobrante."
            texto-confirmar="Cerrar sesión"
            :procesando="corte.processing"
            @confirmar="guardarCorte"
        >
            <div class="space-y-3 text-compacto">
                <div class="flex gap-2">
                    <Button
                        type="button"
                        size="sm"
                        :variant="usarArqueo ? 'default' : 'outline'"
                        @click="usarArqueo = true"
                        >Arqueo por denominación</Button
                    >
                    <Button
                        type="button"
                        size="sm"
                        :variant="usarArqueo ? 'outline' : 'default'"
                        @click="usarArqueo = false"
                        >Solo total</Button
                    >
                </div>
                <div v-if="usarArqueo" class="grid grid-cols-2 gap-x-4 gap-y-1">
                    <label
                        v-for="fila in arqueo"
                        :key="fila.denominacion_centavos"
                        class="flex items-center justify-between gap-2"
                    >
                        <span class="tabular-nums">{{
                            formatearCentavos(fila.denominacion_centavos)
                        }}</span>
                        <Input
                            v-model="fila.cantidad"
                            inputmode="numeric"
                            placeholder="0"
                            :class="[
                                claseInput,
                                'h-7 w-20 text-right tabular-nums',
                            ]"
                        />
                    </label>
                </div>
                <CampoFormulario
                    v-else
                    v-slot="{ id }"
                    etiqueta="Efectivo contado (MXN)"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="corte.contado"
                        inputmode="decimal"
                        :class="[claseInput, 'text-right tabular-nums']"
                    />
                </CampoFormulario>
                <dl class="space-y-0.5 rounded-md border p-2">
                    <div class="flex justify-between">
                        <dt>Esperado</dt>
                        <dd class="tabular-nums">
                            {{ formatearCentavos(efectivo.esperado_centavos) }}
                        </dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>Contado</dt>
                        <dd class="tabular-nums">
                            {{
                                contadoCorte === null
                                    ? '—'
                                    : formatearCentavos(contadoCorte)
                            }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between font-medium">
                        <dt>Diferencia</dt>
                        <dd>
                            <IndicadorEstado
                                v-if="diferenciaCorte !== null"
                                :etiqueta="formatearCentavos(diferenciaCorte)"
                                :tono="tonoDiferencia(diferenciaCorte)"
                            />
                        </dd>
                    </div>
                </dl>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Notas"
                    :error="corte.errors.notas"
                    opcional
                >
                    <Textarea
                        :id="id"
                        v-model="corte.notas"
                        rows="2"
                        maxlength="500"
                    />
                </CampoFormulario>
                <ul
                    v-if="erroresCorte.length > 0"
                    class="text-xs text-danger-foreground"
                    role="alert"
                >
                    <li v-for="e in erroresCorte" :key="e">{{ e }}</li>
                </ul>
            </div>
        </DialogoConfirmacion>
    </div>
</template>
