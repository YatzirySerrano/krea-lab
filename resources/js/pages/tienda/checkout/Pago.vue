<script setup lang="ts">
import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import AvisoModoSimulado from '@/components/tienda/AvisoModoSimulado.vue';
import ReferenciaPago from '@/components/tienda/ReferenciaPago.vue';
import { iniciarOpenpay, tokenizarTarjeta } from '@/lib/openpay';
import { carrito as volverAlCarrito, store } from '@/routes/tienda/pagos';
import type {
    ConfiguracionTarjeta,
    EstadoEtiquetado,
    IntentoPagoCliente,
    PedidoDetalleCliente,
} from '@/types/tiendaEnLinea';

/**
 * Pago del pedido. Con tarjeta, los datos se tokenizan en el navegador con Openpay.js y los campos no tienen
 * `name`: nunca se envían a nuestro servidor. En modo simulado se elige un token de prueba.
 */
const props = defineProps<{
    pedido: PedidoDetalleCliente;
    metodos: EstadoEtiquetado[];
    referenciaPendiente: IntentoPagoCliente | null;
    promocionesNoVigentes: string[];
    simulado: boolean;
    tarjeta: ConfiguracionTarjeta;
}>();

setLayoutProps({ compra: true });

const form = useForm({
    metodo: props.metodos[0]?.valor ?? '',
    token_id: '',
    device_session_id: '',
});

const datosTarjeta = reactive({
    numero: '',
    titular: '',
    mes: '',
    anio: '',
    cvv: '',
});
const tokenSimulado = ref(
    props.tarjeta.simulada ? (props.tarjeta.tokens[0]?.valor ?? '') : '',
);
const errorTarjeta = ref<string | null>(null);
const regresando = ref(false);

function regresarAlCarrito(): void {
    regresando.value = true;
    router.post(
        volverAlCarrito.url(props.pedido.id),
        {},
        {
            onFinish: () => {
                regresando.value = false;
            },
        },
    );
}
const preparando = ref(false);
const listoOpenpay = ref(false);

const configuracionReal = computed(() =>
    props.tarjeta.simulada ? null : props.tarjeta,
);

onMounted(async () => {
    const config = configuracionReal.value;

    if (
        !config ||
        !props.metodos.some((m) => m.valor === 'tarjeta') ||
        !config.merchantId ||
        !config.llavePublica
    ) {
        return;
    }

    try {
        form.device_session_id = await iniciarOpenpay({
            merchantId: config.merchantId,
            llavePublica: config.llavePublica,
            sandbox: config.sandbox,
            script: config.script,
            scriptAntifraude: config.scriptAntifraude,
        });
        listoOpenpay.value = true;
    } catch (error) {
        errorTarjeta.value = (error as Error).message;
    }
});

async function pagar(): Promise<void> {
    errorTarjeta.value = null;

    if (form.metodo === 'tarjeta') {
        if (props.tarjeta.simulada) {
            form.token_id = tokenSimulado.value;
            form.device_session_id = 'simulado'.padEnd(32, '0');
        } else {
            preparando.value = true;

            try {
                form.token_id = await tokenizarTarjeta({
                    card_number: datosTarjeta.numero.replace(/\s+/g, ''),
                    holder_name: datosTarjeta.titular,
                    expiration_month: datosTarjeta.mes,
                    expiration_year: datosTarjeta.anio,
                    cvv2: datosTarjeta.cvv,
                });
            } catch (error) {
                errorTarjeta.value = (error as Error).message;
                preparando.value = false;

                return;
            }

            preparando.value = false;
        }
    } else {
        form.token_id = '';
    }

    form.post(store(props.pedido.id).url, {
        preserveScroll: true,
        onFinish: () => {
            form.token_id = '';
            datosTarjeta.cvv = '';
        },
    });
}

const erroresPago = computed(() =>
    (
        [
            'pago',
            'metodo',
            'pedido',
            'existencias',
            'token_id',
            'device_session_id',
        ] as const
    )
        .map(
            (campo) =>
                (form.errors as Record<string, string | undefined>)[campo],
        )
        .filter((m): m is string => Boolean(m)),
);
</script>

<template>
    <Head title="Pago del pedido">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="flex flex-col">
        <AvisoModoSimulado v-if="simulado" />

        <div
            class="mx-auto flex w-full max-w-3xl flex-col gap-8 px-4 py-10 sm:px-6"
        >
            <header class="flex flex-col gap-1">
                <p class="text-sm text-muted-foreground">
                    Pedido {{ pedido.folio }}
                </p>
                <h1 class="text-3xl font-semibold tracking-tight">Pago</h1>
                <p class="text-lg tabular-nums">
                    Total: {{ formatearCentavos(pedido.totalCentavos) }}
                </p>
            </header>

            <section v-if="referenciaPendiente" class="flex flex-col gap-3">
                <h2 class="text-lg font-medium">Tu referencia de pago</h2>
                <p class="text-sm text-muted-foreground">
                    Ya generaste una referencia para este pedido. Paga con estos
                    datos antes de que venza; te avisaremos cuando se confirme.
                </p>
                <ReferenciaPago :intento="referenciaPendiente" />
                <Link
                    :href="referenciaPendiente.url"
                    class="text-sm underline underline-offset-4"
                    >Ver estado del pago</Link
                >
            </section>

            <section
                v-else-if="promocionesNoVigentes.length > 0"
                class="flex flex-col gap-3 rounded-md border border-destructive/40 p-4"
                role="alert"
            >
                <h2 class="text-lg font-medium">
                    La promoción de este pedido ya no está disponible
                </h2>
                <p class="text-sm">
                    {{ promocionesNoVigentes.join(', ') }} ya no se puede
                    aplicar, así que no podemos cobrarte el precio con
                    descuento. Si vuelves a tu carrito, cancelamos este pedido
                    (sin ningún cargo) y sus productos regresan para que veas el
                    precio actual antes de decidir.
                </p>
                <ul
                    v-if="erroresPago.length"
                    class="text-sm text-destructive"
                >
                    <li v-for="mensaje in erroresPago" :key="mensaje">
                        {{ mensaje }}
                    </li>
                </ul>
                <div>
                    <button
                        type="button"
                        class="inline-flex h-11 items-center justify-center rounded-md bg-foreground px-5 text-sm font-medium text-background hover:opacity-90 disabled:opacity-60"
                        :disabled="regresando"
                        @click="regresarAlCarrito"
                    >
                        Volver al carrito
                    </button>
                </div>
            </section>

            <p
                v-else-if="metodos.length === 0"
                class="text-sm text-destructive"
                role="alert"
            >
                Los pagos en línea no están disponibles por ahora.
            </p>

            <form
                v-else
                class="flex flex-col gap-6"
                novalidate
                @submit.prevent="pagar"
            >
                <ul
                    v-if="erroresPago.length || errorTarjeta"
                    role="alert"
                    class="rounded-md border border-destructive/40 p-3 text-sm text-destructive"
                >
                    <li v-for="mensaje in erroresPago" :key="mensaje">
                        {{ mensaje }}
                    </li>
                    <li v-if="errorTarjeta">{{ errorTarjeta }}</li>
                </ul>

                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-medium">
                        Método de pago
                    </legend>
                    <label
                        v-for="metodo in metodos"
                        :key="metodo.valor"
                        class="flex cursor-pointer items-center gap-3 rounded-md border p-4 text-sm has-[:checked]:border-foreground"
                    >
                        <input
                            v-model="form.metodo"
                            type="radio"
                            name="metodo"
                            :value="metodo.valor"
                        />
                        {{ metodo.etiqueta }}
                    </label>
                </fieldset>

                <div
                    v-if="form.metodo === 'tarjeta'"
                    class="flex flex-col gap-4"
                >
                    <template v-if="tarjeta.simulada">
                        <fieldset class="flex flex-col gap-2 text-sm">
                            <legend class="mb-1 font-medium">
                                Tarjeta de prueba (simulada)
                            </legend>
                            <label
                                v-for="token in tarjeta.tokens"
                                :key="token.valor"
                                class="flex items-center gap-2"
                            >
                                <input
                                    v-model="tokenSimulado"
                                    type="radio"
                                    :value="token.valor"
                                />
                                {{ token.etiqueta }}
                            </label>
                        </fieldset>
                    </template>
                    <div
                        v-else
                        class="grid gap-4 sm:grid-cols-2"
                        aria-describedby="nota-tarjeta"
                    >
                        <div
                            class="flex flex-col gap-1.5 text-sm sm:col-span-2"
                        >
                            <label for="tarjeta-numero" class="font-medium"
                                >Número de tarjeta</label
                            >
                            <input
                                id="tarjeta-numero"
                                v-model="datosTarjeta.numero"
                                autocomplete="cc-number"
                                inputmode="numeric"
                                data-openpay-card="card_number"
                                class="h-11 rounded-md border bg-background px-3"
                            />
                        </div>
                        <div
                            class="flex flex-col gap-1.5 text-sm sm:col-span-2"
                        >
                            <label for="tarjeta-titular" class="font-medium"
                                >Nombre en la tarjeta</label
                            >
                            <input
                                id="tarjeta-titular"
                                v-model="datosTarjeta.titular"
                                autocomplete="cc-name"
                                data-openpay-card="holder_name"
                                class="h-11 rounded-md border bg-background px-3"
                            />
                        </div>
                        <div class="flex gap-3 text-sm">
                            <div class="flex flex-1 flex-col gap-1.5">
                                <label for="tarjeta-mes" class="font-medium"
                                    >Mes (MM)</label
                                >
                                <input
                                    id="tarjeta-mes"
                                    v-model="datosTarjeta.mes"
                                    autocomplete="cc-exp-month"
                                    inputmode="numeric"
                                    maxlength="2"
                                    data-openpay-card="expiration_month"
                                    class="h-11 rounded-md border bg-background px-3"
                                />
                            </div>
                            <div class="flex flex-1 flex-col gap-1.5">
                                <label for="tarjeta-anio" class="font-medium"
                                    >Año (AA)</label
                                >
                                <input
                                    id="tarjeta-anio"
                                    v-model="datosTarjeta.anio"
                                    autocomplete="cc-exp-year"
                                    inputmode="numeric"
                                    maxlength="2"
                                    data-openpay-card="expiration_year"
                                    class="h-11 rounded-md border bg-background px-3"
                                />
                            </div>
                        </div>
                        <div class="flex flex-col gap-1.5 text-sm">
                            <label for="tarjeta-cvv" class="font-medium"
                                >Código de seguridad</label
                            >
                            <input
                                id="tarjeta-cvv"
                                v-model="datosTarjeta.cvv"
                                autocomplete="cc-csc"
                                inputmode="numeric"
                                maxlength="4"
                                type="password"
                                data-openpay-card="cvv2"
                                class="h-11 rounded-md border bg-background px-3"
                            />
                        </div>
                        <p
                            id="nota-tarjeta"
                            class="text-xs text-muted-foreground sm:col-span-2"
                        >
                            Los datos de tu tarjeta se envían cifrados
                            directamente a Openpay; no los guardamos.
                        </p>
                    </div>
                </div>

                <p v-else class="text-sm text-muted-foreground">
                    Generaremos una referencia para que pagues
                    {{
                        form.metodo === 'tienda'
                            ? 'en efectivo en una tienda participante'
                            : 'por transferencia SPEI'
                    }}. Tu pedido se confirma cuando recibamos el pago.
                </p>

                <button
                    type="submit"
                    class="inline-flex h-11 items-center justify-center rounded-md bg-foreground px-5 text-sm font-medium text-background hover:opacity-90 disabled:opacity-60"
                    :disabled="
                        form.processing ||
                        preparando ||
                        (form.metodo === 'tarjeta' &&
                            !tarjeta.simulada &&
                            !listoOpenpay)
                    "
                >
                    {{
                        form.processing || preparando
                            ? 'Procesando…'
                            : form.metodo === 'tarjeta'
                              ? `Pagar ${formatearCentavos(pedido.totalCentavos)}`
                              : 'Generar referencia'
                    }}
                </button>
            </form>
        </div>
    </div>
</template>
