<script setup lang="ts">
import { Head, Link, useForm, useHttp } from '@inertiajs/vue3';
import { Plus, ScanBarcode, Store, Trash2, X } from '@lucide/vue';
import { useDebounceFn, useEventListener } from '@vueuse/core';
import { computed, nextTick, ref, watch } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import SelectorBusqueda from '@/components/comercial/SelectorBusqueda.vue';
import { claseInput } from '@/components/finanzas/estados';
import { nuevaClaveIdempotencia } from '@/components/inventario/formato';
import {
    centavosATexto,
    pesosACentavos,
} from '@/components/puntoVenta/importes';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { clientes, mostrador } from '@/routes/admin/punto-venta';
import {
    cotizar,
    index as sesionesIndex,
    show as sesionShow,
    variantes,
} from '@/routes/admin/punto-venta/sesiones';
import { store as registrarVenta } from '@/routes/admin/punto-venta/sesiones/ventas';
import { show as ticketShow } from '@/routes/admin/punto-venta/tickets';
import type { ResultadoBusqueda } from '@/types/comercial';
import type {
    Cotizacion,
    LineaCarrito,
    SesionMostrador,
    TicketReciente,
    VarianteMostrador,
} from '@/types/puntoVenta';

/**
 * Venta de mostrador: teclado y lector de código (SKU o código de barras exacto + Enter). F2 busca, F9 cobra, Esc limpia la búsqueda.
 * Los importes mostrados vienen de la cotización del servidor; al cobrar el servidor recalcula todo.
 */
const props = defineProps<{
    sesion: SesionMostrador | null;
    recientes: TicketReciente[];
    puedeDescontar: boolean;
    puedeAbrir: boolean;
    hayCajas: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Mostrador', href: mostrador() }] },
});

const campoBusqueda = ref<InstanceType<typeof Input> | null>(null);
const busqueda = ref('');
const resultados = ref<VarianteMostrador[]>([]);
const indiceActivo = ref(0);
const avisoBusqueda = ref<string | null>(null);
const httpBusqueda = useHttp<
    Record<string, never>,
    { resultados: VarianteMostrador[] }
>({});

const carrito = ref<LineaCarrito[]>([]);
const cliente = ref<ResultadoBusqueda | null>(null);
const cupones = ref<string[]>([]);
const cuponNuevo = ref('');

const efectivoRecibido = ref('');
const tarjeta = ref({ monto: '', referencia: '' });
const transferencia = ref({ monto: '', referencia: '' });

function enfocarBusqueda(): void {
    const elemento = campoBusqueda.value?.$el as HTMLInputElement | undefined;
    elemento?.focus();
    elemento?.select();
}

async function buscar(texto: string): Promise<VarianteMostrador[]> {
    if (props.sesion === null || texto.trim() === '') {
        return [];
    }

    try {
        const respuesta = await httpBusqueda.submit(
            variantes(props.sesion.id, { query: { buscar: texto.trim() } }),
        );

        return respuesta.resultados;
    } catch {
        avisoBusqueda.value = 'No se pudo buscar. Intenta de nuevo.';

        return [];
    }
}

const buscarConRetraso = useDebounceFn(async (texto: string) => {
    const encontrados = await buscar(texto);

    if (busqueda.value === texto) {
        resultados.value = encontrados;
        indiceActivo.value = 0;
    }
}, 250);

watch(busqueda, (texto) => {
    avisoBusqueda.value = null;

    if (texto.trim().length >= 2) {
        void buscarConRetraso(texto);
    } else {
        resultados.value = [];
    }
});

function agregar(variante: VarianteMostrador): void {
    const existente = carrito.value.find(
        (l) => l.variante_producto_id === variante.id,
    );

    if (existente) {
        existente.cantidad = /^\d+$/.test(existente.cantidad)
            ? String(Number(existente.cantidad) + 1)
            : existente.cantidad;
    } else {
        carrito.value.push({
            clave: nuevaClaveIdempotencia(),
            variante_producto_id: variante.id,
            nombre: variante.nombre,
            sku: variante.sku,
            precio_centavos: variante.precio_centavos,
            existencia: variante.existencia,
            cantidad: '1',
            descuento: '',
        });
    }

    busqueda.value = '';
    resultados.value = [];
    void nextTick(enfocarBusqueda);
}

/**
 * Enter: un SKU o código de barras exacto (lector) se agrega de inmediato; si no, la opción resaltada de la lista.
 */
async function alPresionarEnter(): Promise<void> {
    const texto = busqueda.value.trim();

    if (texto === '') {
        return;
    }

    const exacta = resultados.value.find((r) => r.exacta);

    if (exacta) {
        agregar(exacta);

        return;
    }

    const encontrados = await buscar(texto);
    const exactaServidor = encontrados.find((r) => r.exacta);

    if (exactaServidor) {
        agregar(exactaServidor);
    } else if (resultados.value[indiceActivo.value]) {
        agregar(resultados.value[indiceActivo.value]);
    } else if (encontrados.length === 1) {
        agregar(encontrados[0]);
    } else {
        resultados.value = encontrados;
        avisoBusqueda.value =
            encontrados.length === 0
                ? `Sin coincidencias para «${texto}».`
                : 'Elige una opción de la lista.';
    }
}

function moverSeleccion(paso: number): void {
    if (resultados.value.length === 0) {
        return;
    }

    indiceActivo.value =
        (indiceActivo.value + paso + resultados.value.length) %
        resultados.value.length;
}

function quitar(indice: number): void {
    carrito.value.splice(indice, 1);
}

function agregarCupon(): void {
    const codigo = cuponNuevo.value.trim().toUpperCase();

    if (codigo !== '' && !cupones.value.includes(codigo)) {
        cupones.value.push(codigo);
    }

    cuponNuevo.value = '';
}

function quitarCupon(codigo: string): void {
    cupones.value = cupones.value.filter((c) => c !== codigo);
}

type DatosCotizacion = {
    cliente_id: number | null;
    lineas: {
        variante_producto_id: number;
        cantidad: string;
        descuento: string;
    }[];
    cupones: string[];
};

function lineasParaEnviar(): DatosCotizacion['lineas'] {
    return carrito.value.map((l) => ({
        variante_producto_id: l.variante_producto_id,
        cantidad: l.cantidad.trim(),
        descuento: props.puedeDescontar ? l.descuento.trim() : '',
    }));
}

const cotizacion = ref<Cotizacion | null>(null);
const errorCotizacion = ref<string | null>(null);
const httpCotizar = useHttp<DatosCotizacion, Cotizacion>({
    cliente_id: null,
    lineas: [],
    cupones: [],
});
let secuenciaCotizacion = 0;

async function recotizar(): Promise<void> {
    if (props.sesion === null || carrito.value.length === 0) {
        cotizacion.value = null;
        errorCotizacion.value = null;

        return;
    }

    const actual = ++secuenciaCotizacion;
    httpCotizar.cliente_id = cliente.value?.id ?? null;
    httpCotizar.lineas = lineasParaEnviar();
    httpCotizar.cupones = [...cupones.value];

    try {
        const respuesta = await httpCotizar.submit(cotizar(props.sesion.id));

        if (actual === secuenciaCotizacion) {
            cotizacion.value = respuesta;
            errorCotizacion.value = null;
        }
    } catch {
        if (actual === secuenciaCotizacion) {
            const errores = Object.values(httpCotizar.errors) as string[];
            errorCotizacion.value =
                errores[0] ?? 'No se pudo calcular el total.';
        }
    }
}

const recotizarConRetraso = useDebounceFn(recotizar, 300);

watch([carrito, cliente, cupones], () => void recotizarConRetraso(), {
    deep: true,
});

const total = computed(() => cotizacion.value?.total_centavos ?? 0);
const montoTarjeta = computed(() => pesosACentavos(tarjeta.value.monto) ?? 0);
const montoTransferencia = computed(
    () => pesosACentavos(transferencia.value.monto) ?? 0,
);
const restanteEfectivo = computed(
    () => total.value - montoTarjeta.value - montoTransferencia.value,
);
const recibido = computed(() =>
    efectivoRecibido.value.trim() === ''
        ? Math.max(restanteEfectivo.value, 0)
        : (pesosACentavos(efectivoRecibido.value) ?? 0),
);
const cambio = computed(() =>
    restanteEfectivo.value >= 0
        ? Math.max(recibido.value - restanteEfectivo.value, 0)
        : 0,
);
const faltante = computed(() =>
    restanteEfectivo.value > 0
        ? Math.max(restanteEfectivo.value - recibido.value, 0)
        : 0,
);

const formulario = useForm({
    cliente_id: null as number | null,
    lineas: [] as DatosCotizacion['lineas'],
    cupones: [] as string[],
    pagos: [] as {
        metodo: string;
        monto?: string;
        recibido?: string;
        referencia?: string;
    }[],
    clave_idempotencia: nuevaClaveIdempotencia(),
});

const puedeCobrar = computed(
    () =>
        props.sesion !== null &&
        carrito.value.length > 0 &&
        cotizacion.value !== null &&
        errorCotizacion.value === null &&
        !httpCotizar.processing &&
        restanteEfectivo.value >= 0 &&
        faltante.value === 0 &&
        !formulario.processing,
);

function cobrar(): void {
    if (props.sesion === null || !puedeCobrar.value) {
        return;
    }

    const pagos: typeof formulario.pagos = [];

    if (montoTarjeta.value > 0) {
        pagos.push({
            metodo: 'tarjeta',
            monto: tarjeta.value.monto.trim(),
            referencia: tarjeta.value.referencia.trim(),
        });
    }

    if (montoTransferencia.value > 0) {
        pagos.push({
            metodo: 'transferencia',
            monto: transferencia.value.monto.trim(),
            referencia: transferencia.value.referencia.trim(),
        });
    }

    if (restanteEfectivo.value > 0) {
        pagos.push({
            metodo: 'efectivo',
            recibido: centavosATexto(recibido.value),
        });
    }

    formulario.cliente_id = cliente.value?.id ?? null;
    formulario.lineas = lineasParaEnviar();
    formulario.cupones = [...cupones.value];
    formulario.pagos = pagos;
    formulario.submit(registrarVenta(props.sesion.id), {
        preserveScroll: true,
    });
}

const erroresVenta = computed(
    () => Object.values(formulario.errors).filter(Boolean) as string[],
);

useEventListener(window, 'keydown', (evento: KeyboardEvent) => {
    if (evento.key === 'F2') {
        evento.preventDefault();
        enfocarBusqueda();
    } else if (evento.key === 'F9') {
        evento.preventDefault();
        cobrar();
    }
});
</script>

<template>
    <Head title="Mostrador" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Mostrador"
            :descripcion="
                sesion
                    ? `${sesion.caja.nombre} · sesión ${sesion.folio} · abierta ${sesion.abierta_en ?? ''}`
                    : 'Abre una sesión de caja para vender.'
            "
        >
            <template v-if="sesion" #acciones>
                <Button as-child size="sm" variant="outline">
                    <Link :href="sesionShow(sesion.id)">Sesión y corte</Link>
                </Button>
            </template>
        </PageHeader>

        <div v-if="!sesion" class="px-4 py-8 md:px-6">
            <EstadoVacio
                :icono="Store"
                titulo="Sin sesión de caja abierta"
                :descripcion="
                    !hayCajas
                        ? 'No hay cajas activas. Pide a Finanzas que configure una.'
                        : puedeAbrir
                          ? 'Abre tu sesión con el fondo contado.'
                          : 'No tienes permiso para abrir sesiones de caja.'
                "
            >
                <template v-if="puedeAbrir && hayCajas" #acciones>
                    <Button as-child size="sm">
                        <Link :href="sesionesIndex()">Abrir sesión</Link>
                    </Button>
                </template>
            </EstadoVacio>
        </div>

        <div
            v-else
            class="grid flex-1 gap-4 px-4 py-4 md:px-6 lg:grid-cols-[minmax(0,1fr)_22rem]"
        >
            <section class="flex min-w-0 flex-col gap-3">
                <div class="relative">
                    <label for="busqueda-mostrador" class="sr-only"
                        >Buscar por SKU, código de barras o nombre</label
                    >
                    <ScanBarcode
                        class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        id="busqueda-mostrador"
                        ref="campoBusqueda"
                        v-model="busqueda"
                        autofocus
                        autocomplete="off"
                        placeholder="Escanea o escribe SKU, código de barras o nombre (F2)"
                        :class="[claseInput, 'h-10 pl-8 font-mono']"
                        role="combobox"
                        aria-controls="resultados-mostrador"
                        :aria-expanded="resultados.length > 0"
                        @keydown.enter.prevent="alPresionarEnter"
                        @keydown.down.prevent="moverSeleccion(1)"
                        @keydown.up.prevent="moverSeleccion(-1)"
                        @keydown.esc="busqueda = ''"
                    />
                    <ul
                        v-if="resultados.length > 0"
                        id="resultados-mostrador"
                        role="listbox"
                        class="absolute z-20 mt-1 max-h-72 w-full overflow-auto rounded-md border bg-popover text-compacto shadow-sm"
                    >
                        <li
                            v-for="(r, i) in resultados"
                            :key="r.id"
                            role="option"
                            :aria-selected="i === indiceActivo"
                            class="flex cursor-pointer items-center justify-between gap-3 px-3 py-1.5"
                            :class="i === indiceActivo ? 'bg-accent' : ''"
                            @mousedown.prevent="agregar(r)"
                        >
                            <span class="min-w-0 truncate">
                                {{ r.nombre }}
                                <span
                                    class="font-mono text-xs text-muted-foreground"
                                    >{{ r.sku }}</span
                                >
                            </span>
                            <span class="shrink-0 text-right tabular-nums">
                                {{ formatearCentavos(r.precio_centavos) }}
                                <span
                                    v-if="r.existencia !== null"
                                    class="block text-xs text-muted-foreground"
                                    >Exist. {{ r.existencia }}</span
                                >
                            </span>
                        </li>
                    </ul>
                    <p
                        v-if="avisoBusqueda"
                        class="mt-1 text-xs text-muted-foreground"
                        role="status"
                    >
                        {{ avisoBusqueda }}
                    </p>
                </div>

                <div class="overflow-x-auto rounded-md border">
                    <table class="w-full text-compacto">
                        <thead
                            class="bg-muted/40 text-xs text-muted-foreground"
                        >
                            <tr>
                                <th class="px-2 py-1.5 text-left font-medium">
                                    Artículo
                                </th>
                                <th
                                    class="w-24 px-2 py-1.5 text-right font-medium"
                                >
                                    Precio
                                </th>
                                <th
                                    class="w-24 px-2 py-1.5 text-right font-medium"
                                >
                                    Cant.
                                </th>
                                <th
                                    v-if="puedeDescontar"
                                    class="w-28 px-2 py-1.5 text-right font-medium"
                                >
                                    Desc. ($)
                                </th>
                                <th
                                    class="w-28 px-2 py-1.5 text-right font-medium"
                                >
                                    Importe
                                </th>
                                <th class="w-10 px-2 py-1.5">
                                    <span class="sr-only">Quitar</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="carrito.length === 0">
                                <td
                                    :colspan="puedeDescontar ? 6 : 5"
                                    class="px-3 py-8 text-center text-muted-foreground"
                                >
                                    Escanea un artículo para empezar.
                                </td>
                            </tr>
                            <tr
                                v-for="(linea, i) in carrito"
                                :key="linea.clave"
                                class="border-t"
                            >
                                <td class="px-2 py-1">
                                    {{ linea.nombre }}
                                    <span
                                        class="block font-mono text-xs text-muted-foreground"
                                    >
                                        {{ linea.sku }}
                                        <template
                                            v-if="linea.existencia !== null"
                                        >
                                            · exist.
                                            {{ linea.existencia }}</template
                                        >
                                    </span>
                                </td>
                                <td class="px-2 py-1 text-right tabular-nums">
                                    {{
                                        formatearCentavos(linea.precio_centavos)
                                    }}
                                </td>
                                <td class="px-2 py-1">
                                    <Input
                                        v-model="linea.cantidad"
                                        inputmode="decimal"
                                        :aria-label="`Cantidad de ${linea.nombre}`"
                                        :class="[
                                            claseInput,
                                            'h-7 text-right tabular-nums',
                                        ]"
                                    />
                                </td>
                                <td v-if="puedeDescontar" class="px-2 py-1">
                                    <Input
                                        v-model="linea.descuento"
                                        inputmode="decimal"
                                        placeholder="0.00"
                                        :aria-label="`Descuento de ${linea.nombre}`"
                                        :class="[
                                            claseInput,
                                            'h-7 text-right tabular-nums',
                                        ]"
                                    />
                                </td>
                                <td class="px-2 py-1 text-right tabular-nums">
                                    <template v-if="cotizacion?.lineas[i]">
                                        {{
                                            formatearCentavos(
                                                cotizacion.lineas[i]
                                                    .total_centavos,
                                            )
                                        }}
                                        <span
                                            v-if="
                                                cotizacion.lineas[i]
                                                    .descuento_centavos > 0
                                            "
                                            class="block text-xs text-muted-foreground"
                                            >−{{
                                                formatearCentavos(
                                                    cotizacion.lineas[i]
                                                        .descuento_centavos,
                                                )
                                            }}</span
                                        >
                                    </template>
                                    <span v-else class="text-muted-foreground"
                                        >—</span
                                    >
                                </td>
                                <td class="px-2 py-1 text-right">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        class="size-7"
                                        :aria-label="`Quitar ${linea.nombre}`"
                                        @click="quitar(i)"
                                        ><Trash2
                                    /></Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="recientes.length > 0" class="text-compacto">
                    <h2 class="mb-1 text-xs font-medium text-muted-foreground">
                        Últimos tickets de la sesión
                    </h2>
                    <ul class="divide-y rounded-md border">
                        <li
                            v-for="t in recientes"
                            :key="t.id"
                            class="flex items-center justify-between gap-3 px-3 py-1"
                        >
                            <Link
                                :href="ticketShow(t.id)"
                                class="font-mono underline-offset-2 hover:underline"
                                >{{ t.folio }}</Link
                            >
                            <span class="text-xs text-muted-foreground">{{
                                t.hora
                            }}</span>
                            <IndicadorEstado
                                :etiqueta="t.estado_etiqueta"
                                :tono="
                                    t.estado === 'cancelada'
                                        ? 'peligro'
                                        : 'exito'
                                "
                            />
                            <span class="tabular-nums">{{
                                formatearCentavos(t.total_centavos)
                            }}</span>
                        </li>
                    </ul>
                </div>
            </section>

            <aside class="flex flex-col gap-3 text-compacto">
                <CampoFormulario v-slot="{ id }" etiqueta="Cliente" opcional>
                    <SelectorBusqueda
                        :id="id"
                        v-model="cliente"
                        :ruta="clientes"
                        placeholder="Público en general"
                    />
                </CampoFormulario>

                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Cupón"
                    opcional
                    :error="formulario.errors.cupones"
                >
                    <div class="flex gap-2">
                        <Input
                            :id="id"
                            v-model="cuponNuevo"
                            autocomplete="off"
                            :class="[claseInput, 'font-mono uppercase']"
                            @keydown.enter.prevent="agregarCupon"
                        />
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            aria-label="Agregar cupón"
                            @click="agregarCupon"
                            ><Plus
                        /></Button>
                    </div>
                    <ul
                        v-if="cupones.length > 0"
                        class="mt-1 flex flex-wrap gap-1"
                    >
                        <li
                            v-for="c in cupones"
                            :key="c"
                            class="inline-flex items-center gap-1 rounded border px-1.5 font-mono text-xs"
                        >
                            {{ c }}
                            <button
                                type="button"
                                class="text-muted-foreground hover:text-foreground"
                                :aria-label="`Quitar cupón ${c}`"
                                @click="quitarCupon(c)"
                            >
                                <X class="size-3" />
                            </button>
                        </li>
                    </ul>
                </CampoFormulario>

                <dl class="space-y-1 rounded-md border p-3">
                    <div class="flex justify-between">
                        <dt class="text-muted-foreground">Subtotal</dt>
                        <dd class="tabular-nums">
                            {{
                                formatearCentavos(
                                    cotizacion?.subtotal_centavos ?? 0,
                                )
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-muted-foreground">Impuestos</dt>
                        <dd class="tabular-nums">
                            {{
                                formatearCentavos(
                                    cotizacion?.impuesto_centavos ?? 0,
                                )
                            }}
                        </dd>
                    </div>
                    <div
                        v-for="p in cotizacion?.promociones ?? []"
                        :key="p.nombre + (p.cupon ?? '')"
                        class="flex justify-between text-xs"
                    >
                        <dt>
                            {{ p.nombre }}
                            <span v-if="p.cupon" class="font-mono"
                                >({{ p.cupon }})</span
                            >
                        </dt>
                        <dd class="tabular-nums">
                            −{{ formatearCentavos(p.descuento_centavos) }}
                        </dd>
                    </div>
                    <div
                        class="flex items-baseline justify-between border-t pt-2"
                    >
                        <dt class="font-medium">Total</dt>
                        <dd class="text-xl font-semibold tabular-nums">
                            {{ formatearCentavos(total) }}
                        </dd>
                    </div>
                    <p
                        v-for="aviso in cotizacion?.avisos ?? []"
                        :key="aviso"
                        class="text-xs text-warning-foreground"
                    >
                        {{ aviso }}
                    </p>
                    <p
                        v-if="errorCotizacion"
                        class="text-xs text-danger-foreground"
                        role="alert"
                    >
                        {{ errorCotizacion }}
                    </p>
                </dl>

                <fieldset class="space-y-2 rounded-md border p-3">
                    <legend
                        class="px-1 text-xs font-medium text-muted-foreground"
                    >
                        Pago
                    </legend>
                    <div
                        v-if="sesion.caja.tarjeta"
                        class="grid grid-cols-2 gap-2"
                    >
                        <CampoFormulario
                            v-slot="{ id }"
                            etiqueta="Tarjeta ($)"
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="tarjeta.monto"
                                inputmode="decimal"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id }"
                            etiqueta="Autorización"
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="tarjeta.referencia"
                                maxlength="60"
                                autocomplete="off"
                                :class="[claseInput, 'font-mono']"
                            />
                        </CampoFormulario>
                    </div>
                    <div
                        v-if="sesion.caja.transferencia"
                        class="grid grid-cols-2 gap-2"
                    >
                        <CampoFormulario
                            v-slot="{ id }"
                            etiqueta="Transferencia ($)"
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="transferencia.monto"
                                inputmode="decimal"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id }"
                            etiqueta="Referencia"
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="transferencia.referencia"
                                maxlength="60"
                                autocomplete="off"
                                :class="[claseInput, 'font-mono']"
                            />
                        </CampoFormulario>
                    </div>
                    <p
                        v-if="sesion.caja.tarjeta"
                        class="text-xs text-muted-foreground"
                    >
                        Terminal externa: captura solo el número de
                        autorización, nunca datos de la tarjeta.
                    </p>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Efectivo recibido ($)"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="efectivoRecibido"
                            inputmode="decimal"
                            :placeholder="
                                restanteEfectivo > 0
                                    ? centavosATexto(restanteEfectivo)
                                    : '0.00'
                            "
                            :class="[
                                claseInput,
                                'h-9 text-right text-base tabular-nums',
                            ]"
                        />
                    </CampoFormulario>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground"
                            >Efectivo a cobrar</span
                        >
                        <span class="tabular-nums">{{
                            formatearCentavos(Math.max(restanteEfectivo, 0))
                        }}</span>
                    </div>
                    <div class="flex justify-between font-medium">
                        <span>Cambio</span>
                        <span class="tabular-nums">{{
                            formatearCentavos(cambio)
                        }}</span>
                    </div>
                    <p
                        v-if="faltante > 0"
                        class="text-xs text-danger-foreground"
                    >
                        Faltan {{ formatearCentavos(faltante) }}.
                    </p>
                    <p
                        v-if="restanteEfectivo < 0"
                        class="text-xs text-danger-foreground"
                    >
                        Los pagos con tarjeta o transferencia exceden el total.
                    </p>
                </fieldset>

                <ul
                    v-if="erroresVenta.length > 0"
                    class="space-y-0.5 text-xs text-danger-foreground"
                    role="alert"
                >
                    <li v-for="e in erroresVenta" :key="e">{{ e }}</li>
                </ul>

                <Button
                    type="button"
                    class="h-11 text-base"
                    :disabled="!puedeCobrar"
                    @click="cobrar"
                >
                    Cobrar {{ formatearCentavos(total) }} (F9)
                </Button>
            </aside>
        </div>
    </div>
</template>
