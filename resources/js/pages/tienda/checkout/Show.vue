<script setup lang="ts">
import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { store } from '@/routes/tienda/checkout';
import type {
    DireccionGuardada,
    EnlaceLegal,
    OpcionEnvioPublica,
    ResumenCarritoPublico,
} from '@/types/tiendaEnLinea';

/**
 * Checkout: contacto, entrega, envío y aceptación de términos. Las opciones y costos de envío se recalculan en
 * el servidor por código postal (recarga parcial de `envio`); el total final lo calcula el servidor al crear
 * el pedido.
 */
const props = defineProps<{
    resumen: ResumenCarritoPublico;
    contacto: { nombre: string; correo: string; telefono: string | null };
    direcciones: DireccionGuardada[];
    envio: { codigoPostal: string | null; opciones: OpcionEnvioPublica[] };
    legales: {
        terminos: EnlaceLegal;
        privacidad: EnlaceLegal;
        devoluciones: EnlaceLegal;
    };
    pagosDisponibles: boolean;
    carritoUrl: string;
}>();

setLayoutProps({ compra: true });

const predeterminada =
    props.direcciones.find((d) => d.predeterminada) ?? props.direcciones[0];

const form = useForm({
    telefono: props.contacto.telefono ?? '',
    metodo_envio_id: (props.envio.opciones[0]?.id ?? null) as number | null,
    direccion_id: (predeterminada?.id ?? null) as number | null,
    direccion: {
        destinatario: props.contacto.nombre,
        telefono: '',
        calle: '',
        numero_exterior: '',
        numero_interior: '',
        colonia: '',
        municipio: '',
        estado: '',
        codigo_postal: '',
        referencias: '',
    },
    guardar_direccion: true,
    notas: '',
    acepta_terminos: false,
});

const opcionElegida = computed(
    () =>
        props.envio.opciones.find((o) => o.id === form.metodo_envio_id) ?? null,
);
const requiereDireccion = computed(
    () => opcionElegida.value?.requiereDireccion ?? true,
);
/** Sin opciones a domicilio aún (sin código postal), la dirección se muestra para poder cotizarlas. */
const mostrarDireccion = computed(
    () =>
        requiereDireccion.value ||
        !props.envio.opciones.some((o) => o.requiereDireccion),
);
const nuevaDireccion = computed(() => form.direccion_id === null);
const costoEnvio = computed(() => opcionElegida.value?.costoCentavos ?? 0);
const total = computed(() => props.resumen.totalCentavos + costoEnvio.value);

function recotizar(codigoPostal: string | null): void {
    if (codigoPostal === props.envio.codigoPostal) {
        return;
    }

    router.reload({
        only: ['envio'],
        data: { codigo_postal: codigoPostal ?? '' },
        onSuccess: () => {
            if (
                !props.envio.opciones.some((o) => o.id === form.metodo_envio_id)
            ) {
                form.metodo_envio_id = props.envio.opciones[0]?.id ?? null;
            }
        },
    });
}

watch(
    () => form.direccion_id,
    (id) => {
        const guardada = props.direcciones.find((d) => d.id === id);

        if (guardada) {
            recotizar(guardada.codigoPostal);
        }
    },
);

watch(
    () => form.direccion.codigo_postal,
    (cp) => {
        if (nuevaDireccion.value && /^\d{5}$/.test(cp)) {
            recotizar(cp);
        }
    },
);

function plazo(opcion: OpcionEnvioPublica): string | null {
    const { diasEntregaMinimo: min, diasEntregaMaximo: max } = opcion;

    if (min === null && max === null) {
        return null;
    }

    if (min !== null && max !== null && min !== max) {
        return `${min} a ${max} días hábiles`;
    }

    const dias = max ?? min;

    return `${dias} ${dias === 1 ? 'día hábil' : 'días hábiles'}`;
}

function enviar(): void {
    form.transform((datos) => ({
        ...datos,
        direccion:
            requiereDireccion.value && datos.direccion_id === null
                ? datos.direccion
                : null,
        direccion_id: requiereDireccion.value ? datos.direccion_id : null,
    })).post(store().url, { preserveScroll: true });
}

const erroresGenerales = computed(() =>
    (
        [
            'carrito',
            'cupon',
            'existencias',
            'metodo_envio_id',
            'direccion_id',
            'direccion',
        ] as const
    )
        .map(
            (campo) =>
                (form.errors as Record<string, string | undefined>)[campo],
        )
        .filter((mensaje): mensaje is string => Boolean(mensaje)),
);

const campos = [
    {
        clave: 'destinatario',
        etiqueta: 'Nombre de quien recibe',
        auto: 'name',
        ancho: 'sm:col-span-2',
    },
    {
        clave: 'calle',
        etiqueta: 'Calle',
        auto: 'address-line1',
        ancho: 'sm:col-span-2',
    },
    {
        clave: 'numero_exterior',
        etiqueta: 'Número exterior',
        auto: 'off',
        ancho: '',
    },
    {
        clave: 'numero_interior',
        etiqueta: 'Número interior (opcional)',
        auto: 'off',
        ancho: '',
    },
    {
        clave: 'colonia',
        etiqueta: 'Colonia',
        auto: 'address-level3',
        ancho: '',
    },
    {
        clave: 'codigo_postal',
        etiqueta: 'Código postal',
        auto: 'postal-code',
        ancho: '',
    },
    {
        clave: 'municipio',
        etiqueta: 'Municipio o alcaldía',
        auto: 'address-level2',
        ancho: '',
    },
    { clave: 'estado', etiqueta: 'Estado', auto: 'address-level1', ancho: '' },
    {
        clave: 'referencias',
        etiqueta: 'Referencias (opcional)',
        auto: 'off',
        ancho: 'sm:col-span-2',
    },
] as const;
</script>

<template>
    <Head title="Finalizar compra">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div
        class="mx-auto flex w-full max-w-5xl flex-col gap-8 px-4 py-10 sm:px-6"
    >
        <div class="flex flex-col gap-2">
            <Link
                :href="carritoUrl"
                class="text-sm underline underline-offset-4"
                >Volver al carrito</Link
            >
            <h1 class="text-3xl font-semibold tracking-tight">
                Finalizar compra
            </h1>
        </div>

        <form
            class="grid gap-10 lg:grid-cols-[1fr_20rem]"
            novalidate
            @submit.prevent="enviar"
        >
            <div class="flex flex-col gap-10">
                <ul
                    v-if="erroresGenerales.length"
                    role="alert"
                    class="rounded-md border border-destructive/40 p-3 text-sm text-destructive"
                >
                    <li v-for="mensaje in erroresGenerales" :key="mensaje">
                        {{ mensaje }}
                    </li>
                </ul>

                <section
                    aria-labelledby="titulo-contacto"
                    class="flex flex-col gap-4"
                >
                    <h2 id="titulo-contacto" class="text-lg font-medium">
                        Contacto
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{ contacto.nombre }} · {{ contacto.correo }}
                    </p>
                    <div class="flex flex-col gap-1.5 text-sm">
                        <label for="telefono" class="font-medium"
                            >Teléfono</label
                        >
                        <input
                            id="telefono"
                            v-model="form.telefono"
                            type="tel"
                            autocomplete="tel"
                            inputmode="tel"
                            class="h-11 rounded-md border bg-background px-3"
                            :aria-invalid="
                                form.errors.telefono ? 'true' : undefined
                            "
                        />
                        <p
                            v-if="form.errors.telefono"
                            class="text-xs text-destructive"
                        >
                            {{ form.errors.telefono }}
                        </p>
                    </div>
                </section>

                <section
                    aria-labelledby="titulo-envio"
                    class="flex flex-col gap-4"
                >
                    <h2 id="titulo-envio" class="text-lg font-medium">
                        Entrega
                    </h2>
                    <p
                        v-if="envio.opciones.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        {{
                            envio.codigoPostal
                                ? 'No hay métodos de entrega disponibles para este código postal.'
                                : 'Indica tu código postal para ver las opciones de entrega.'
                        }}
                    </p>
                    <fieldset v-else class="flex flex-col gap-2">
                        <legend class="sr-only">Método de entrega</legend>
                        <label
                            v-for="opcion in envio.opciones"
                            :key="opcion.id"
                            class="flex cursor-pointer items-start gap-3 rounded-md border p-4 text-sm has-[:checked]:border-foreground"
                        >
                            <input
                                v-model="form.metodo_envio_id"
                                type="radio"
                                name="metodo_envio_id"
                                :value="opcion.id"
                                class="mt-1"
                            />
                            <span class="flex flex-1 flex-col gap-0.5">
                                <span
                                    class="flex justify-between gap-2 font-medium"
                                >
                                    {{ opcion.nombre }}
                                    <span class="tabular-nums">{{
                                        opcion.gratis ||
                                        opcion.costoCentavos === 0
                                            ? 'Sin costo'
                                            : formatearCentavos(
                                                  opcion.costoCentavos,
                                              )
                                    }}</span>
                                </span>
                                <span
                                    v-if="plazo(opcion)"
                                    class="text-muted-foreground"
                                    >{{ plazo(opcion) }}</span
                                >
                                <span
                                    v-if="opcion.descripcion"
                                    class="text-muted-foreground"
                                    >{{ opcion.descripcion }}</span
                                >
                                <span
                                    v-if="
                                        opcion.instrucciones &&
                                        form.metodo_envio_id === opcion.id
                                    "
                                    class="whitespace-pre-line text-muted-foreground"
                                    >{{ opcion.instrucciones }}</span
                                >
                            </span>
                        </label>
                    </fieldset>

                    <div v-if="mostrarDireccion" class="flex flex-col gap-4">
                        <fieldset
                            v-if="direcciones.length"
                            class="flex flex-col gap-2"
                        >
                            <legend class="mb-1 text-sm font-medium">
                                Dirección de entrega
                            </legend>
                            <label
                                v-for="direccion in direcciones"
                                :key="direccion.id"
                                class="flex cursor-pointer items-start gap-3 rounded-md border p-3 text-sm has-[:checked]:border-foreground"
                            >
                                <input
                                    v-model="form.direccion_id"
                                    type="radio"
                                    name="direccion_id"
                                    :value="direccion.id"
                                    class="mt-1"
                                />
                                <span>
                                    <span class="block font-medium">{{
                                        direccion.etiqueta ??
                                        direccion.destinatario
                                    }}</span>
                                    <span class="block text-muted-foreground"
                                        >{{ direccion.resumen }}, C.P.
                                        {{ direccion.codigoPostal }}</span
                                    >
                                </span>
                            </label>
                            <label
                                class="flex cursor-pointer items-center gap-3 rounded-md border p-3 text-sm has-[:checked]:border-foreground"
                            >
                                <input
                                    v-model="form.direccion_id"
                                    type="radio"
                                    name="direccion_id"
                                    :value="null"
                                />
                                Usar otra dirección
                            </label>
                        </fieldset>

                        <div
                            v-if="nuevaDireccion"
                            class="grid gap-4 sm:grid-cols-2"
                        >
                            <div
                                v-for="campo in campos"
                                :key="campo.clave"
                                class="flex flex-col gap-1.5 text-sm"
                                :class="campo.ancho"
                            >
                                <label
                                    :for="`direccion-${campo.clave}`"
                                    class="font-medium"
                                    >{{ campo.etiqueta }}</label
                                >
                                <input
                                    :id="`direccion-${campo.clave}`"
                                    v-model="form.direccion[campo.clave]"
                                    type="text"
                                    :autocomplete="campo.auto"
                                    :inputmode="
                                        campo.clave === 'codigo_postal'
                                            ? 'numeric'
                                            : undefined
                                    "
                                    :maxlength="
                                        campo.clave === 'codigo_postal'
                                            ? 5
                                            : undefined
                                    "
                                    class="h-11 rounded-md border bg-background px-3"
                                />
                                <p
                                    v-if="
                                        (
                                            form.errors as Record<
                                                string,
                                                string | undefined
                                            >
                                        )[`direccion.${campo.clave}`]
                                    "
                                    class="text-xs text-destructive"
                                >
                                    {{
                                        (
                                            form.errors as Record<
                                                string,
                                                string | undefined
                                            >
                                        )[`direccion.${campo.clave}`]
                                    }}
                                </p>
                            </div>
                            <label
                                class="flex items-center gap-2 text-sm sm:col-span-2"
                            >
                                <input
                                    v-model="form.guardar_direccion"
                                    type="checkbox"
                                />
                                Guardar esta dirección en mi cuenta
                            </label>
                        </div>
                    </div>
                </section>

                <section
                    aria-labelledby="titulo-notas"
                    class="flex flex-col gap-2 text-sm"
                >
                    <h2 id="titulo-notas" class="text-lg font-medium">
                        Notas (opcional)
                    </h2>
                    <label for="notas" class="sr-only"
                        >Notas para tu pedido</label
                    >
                    <textarea
                        id="notas"
                        v-model="form.notas"
                        rows="3"
                        maxlength="1000"
                        class="rounded-md border bg-background px-3 py-2"
                    />
                </section>
            </div>

            <aside
                class="flex h-fit flex-col gap-4 rounded-md border bg-surface p-5 lg:sticky lg:top-[calc(var(--altura-encabezado)+1rem)]"
                aria-labelledby="titulo-resumen"
            >
                <h2 id="titulo-resumen" class="font-medium">Tu pedido</h2>
                <ul class="flex flex-col gap-2 text-sm">
                    <li
                        v-for="linea in resumen.lineas"
                        :key="linea.id"
                        class="flex justify-between gap-3"
                    >
                        <span class="min-w-0">
                            {{ linea.producto }}
                            <span
                                v-if="linea.variante"
                                class="text-muted-foreground"
                                >· {{ linea.variante }}</span
                            >
                            <span class="text-muted-foreground">
                                × {{ linea.cantidad }}</span
                            >
                        </span>
                        <span class="tabular-nums">{{
                            formatearCentavos(linea.totalCentavos ?? 0)
                        }}</span>
                    </li>
                </ul>
                <dl class="flex flex-col gap-2 border-t pt-3 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-muted-foreground">Productos</dt>
                        <dd class="tabular-nums">
                            {{ formatearCentavos(resumen.subtotalCentavos) }}
                        </dd>
                    </div>
                    <div
                        v-for="promocion in resumen.promociones"
                        :key="promocion.nombre"
                        class="flex justify-between gap-3"
                    >
                        <dt class="text-muted-foreground">
                            {{ promocion.nombre }}
                            <span v-if="promocion.codigoCupon">
                                · {{ promocion.codigoCupon }}</span
                            >
                        </dt>
                        <dd class="tabular-nums">
                            −{{
                                formatearCentavos(promocion.descuentoCentavos)
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-muted-foreground">Envío</dt>
                        <dd class="tabular-nums">
                            {{
                                opcionElegida
                                    ? costoEnvio === 0
                                        ? 'Sin costo'
                                        : formatearCentavos(costoEnvio)
                                    : '—'
                            }}
                        </dd>
                    </div>
                    <div
                        class="flex justify-between border-t pt-2 text-base font-medium"
                    >
                        <dt>Total</dt>
                        <dd class="tabular-nums">
                            {{ formatearCentavos(total) }}
                        </dd>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Precios en MXN con impuestos incluidos.
                    </p>
                </dl>

                <div class="flex flex-col gap-1.5 text-sm">
                    <label class="flex items-start gap-2">
                        <input
                            id="acepta-terminos"
                            v-model="form.acepta_terminos"
                            type="checkbox"
                            class="mt-1"
                        />
                        <span>
                            Acepto los
                            <a
                                v-if="legales.terminos"
                                :href="legales.terminos.url"
                                target="_blank"
                                rel="noopener"
                                class="underline underline-offset-4"
                                >términos y condiciones</a
                            >
                            <template v-else>términos y condiciones</template>
                            <template v-if="legales.privacidad">
                                y el
                                <a
                                    :href="legales.privacidad.url"
                                    target="_blank"
                                    rel="noopener"
                                    class="underline underline-offset-4"
                                    >aviso de privacidad</a
                                ></template
                            >.
                        </span>
                    </label>
                    <p
                        v-if="form.errors.acepta_terminos"
                        class="text-xs text-destructive"
                    >
                        {{ form.errors.acepta_terminos }}
                    </p>
                    <a
                        v-if="legales.devoluciones"
                        :href="legales.devoluciones.url"
                        target="_blank"
                        rel="noopener"
                        class="text-xs text-muted-foreground underline underline-offset-4"
                        >Política de cambios y devoluciones</a
                    >
                </div>

                <p
                    v-if="!pagosDisponibles"
                    class="text-sm text-destructive"
                    role="alert"
                >
                    Los pagos en línea no están disponibles por ahora.
                </p>
                <p
                    v-if="resumen.cupon && !resumen.cupon.aplicado"
                    class="text-sm text-destructive"
                    role="alert"
                >
                    El cupón {{ resumen.cupon.codigo }} no se aplica{{
                        resumen.cupon.mensaje
                            ? `: ${resumen.cupon.mensaje}`
                            : '.'
                    }}
                    <Link
                        :href="carritoUrl"
                        class="underline underline-offset-4"
                        >Revísalo en tu carrito</Link
                    >.
                </p>
                <button
                    type="submit"
                    class="inline-flex h-11 items-center justify-center rounded-md bg-foreground px-5 text-sm font-medium text-background hover:opacity-90 disabled:opacity-60"
                    :disabled="
                        form.processing || !pagosDisponibles || !opcionElegida
                    "
                >
                    {{
                        form.processing
                            ? 'Creando pedido…'
                            : 'Continuar al pago'
                    }}
                </button>
            </aside>
        </form>
    </div>
</template>
