<script setup lang="ts">
import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import ImagenMedio from '@/components/tienda/ImagenMedio.vue';
import {
    destroy as quitarCuponRuta,
    store as aplicarCuponRuta,
} from '@/routes/tienda/carrito/cupon';
import { destroy, update } from '@/routes/tienda/carrito/lineas';
import { login } from '@/routes';
import type { ResumenCarritoPublico } from '@/types/tiendaEnLinea';

/**
 * Carrito. Precios, totales, existencias y promociones vienen del servidor; al cambiar una cantidad o el cupón se
 * recalcula allá (el descuento nunca se calcula en el navegador).
 */
defineProps<{
    carrito: ResumenCarritoPublico & { puedeComprar: boolean };
    checkoutUrl: string;
    catalogoUrl: string;
    requiereCuenta: boolean;
}>();

setLayoutProps({ compra: true });

const procesando = ref<number | null>(null);
const formCupon = useForm({ codigo: '' });

function aplicarCupon(): void {
    formCupon.post(aplicarCuponRuta().url, {
        preserveScroll: true,
        onSuccess: () => formCupon.reset(),
    });
}

function quitarCupon(): void {
    router.delete(quitarCuponRuta().url, { preserveScroll: true });
}

function cambiarCantidad(id: number, cantidad: number): void {
    if (!Number.isInteger(cantidad) || cantidad < 1) {
        return;
    }

    procesando.value = id;
    router.patch(
        update(id).url,
        { cantidad },
        {
            preserveScroll: true,
            onFinish: () => {
                procesando.value = null;
            },
        },
    );
}

function quitar(id: number): void {
    procesando.value = id;
    router.delete(destroy(id).url, {
        preserveScroll: true,
        onFinish: () => {
            procesando.value = null;
        },
    });
}
</script>

<template>
    <Head title="Carrito">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div
        class="mx-auto flex w-full max-w-5xl flex-col gap-8 px-4 py-10 sm:px-6"
    >
        <h1 class="text-3xl font-semibold tracking-tight">Tu carrito</h1>

        <div
            v-if="carrito.lineas.length === 0"
            class="flex flex-col items-start gap-4 border-t pt-8"
        >
            <p class="text-muted-foreground">Tu carrito está vacío.</p>
            <Link
                :href="catalogoUrl"
                class="inline-flex h-11 items-center rounded-md bg-foreground px-5 text-sm font-medium text-background hover:opacity-90"
                >Ver el catálogo</Link
            >
        </div>

        <div v-else class="grid gap-10 lg:grid-cols-[1fr_20rem]">
            <ul class="divide-y border-y" aria-label="Productos en el carrito">
                <li
                    v-for="linea in carrito.lineas"
                    :key="linea.id"
                    class="flex gap-4 py-5"
                    :aria-busy="procesando === linea.id ? 'true' : undefined"
                >
                    <div
                        class="size-24 shrink-0 overflow-hidden rounded-md bg-muted"
                    >
                        <ImagenMedio
                            v-if="linea.medio"
                            :medio="linea.medio"
                            sizes="96px"
                            clase="size-full object-cover"
                        />
                    </div>
                    <div class="flex min-w-0 flex-1 flex-col gap-2">
                        <div
                            class="flex flex-wrap items-start justify-between gap-2"
                        >
                            <div class="min-w-0">
                                <Link
                                    v-if="linea.url"
                                    :href="linea.url"
                                    class="font-medium hover:underline"
                                    >{{ linea.producto }}</Link
                                >
                                <span v-else class="font-medium">{{
                                    linea.producto
                                }}</span>
                                <p
                                    v-if="linea.variante"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ linea.variante }}
                                </p>
                                <ul
                                    v-if="linea.personalizacion.length"
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    <li
                                        v-for="valor in linea.personalizacion"
                                        :key="valor.etiqueta"
                                    >
                                        {{ valor.etiqueta }}: {{ valor.valor }}
                                    </li>
                                </ul>
                            </div>
                            <div
                                v-if="linea.totalCentavos !== null"
                                class="text-right"
                            >
                                <p class="font-medium tabular-nums">
                                    {{ formatearCentavos(linea.totalCentavos) }}
                                </p>
                                <p
                                    v-if="linea.descuentoCentavos > 0"
                                    class="text-sm text-muted-foreground tabular-nums"
                                >
                                    Descuento −{{
                                        formatearCentavos(
                                            linea.descuentoCentavos,
                                        )
                                    }}
                                </p>
                            </div>
                        </div>
                        <p
                            v-if="linea.error"
                            class="text-sm text-destructive"
                            role="alert"
                        >
                            {{ linea.error }}
                        </p>
                        <div class="flex items-center gap-3 text-sm">
                            <label :for="`cantidad-${linea.id}`" class="sr-only"
                                >Cantidad de {{ linea.producto }}</label
                            >
                            <input
                                :id="`cantidad-${linea.id}`"
                                type="number"
                                min="1"
                                :max="
                                    linea.maximo > 0 ? linea.maximo : undefined
                                "
                                inputmode="numeric"
                                :value="linea.cantidad"
                                class="h-10 w-20 rounded-md border bg-background px-3"
                                :disabled="procesando === linea.id"
                                @change="
                                    cambiarCantidad(
                                        linea.id,
                                        Number(
                                            ($event.target as HTMLInputElement)
                                                .value,
                                        ),
                                    )
                                "
                            />
                            <span
                                v-if="linea.precioUnitarioCentavos !== null"
                                class="text-muted-foreground tabular-nums"
                                >{{
                                    formatearCentavos(
                                        linea.precioUnitarioCentavos,
                                    )
                                }}
                                c/u</span
                            >
                            <button
                                type="button"
                                class="ml-auto underline underline-offset-4 hover:text-destructive"
                                :disabled="procesando === linea.id"
                                @click="quitar(linea.id)"
                            >
                                Quitar
                            </button>
                        </div>
                    </div>
                </li>
            </ul>

            <aside
                class="flex h-fit flex-col gap-4 rounded-md border bg-surface p-5"
                aria-labelledby="resumen-carrito"
            >
                <h2 id="resumen-carrito" class="font-medium">Resumen</h2>
                <dl class="flex flex-col gap-2 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-muted-foreground">
                            Productos ({{ carrito.cantidad }})
                        </dt>
                        <dd class="tabular-nums">
                            {{ formatearCentavos(carrito.subtotalCentavos) }}
                        </dd>
                    </div>
                    <div
                        v-for="promocion in carrito.promociones"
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
                    <div
                        v-if="carrito.descuentoCentavos > 0"
                        class="flex justify-between border-t pt-2 font-medium"
                    >
                        <dt>Total de productos</dt>
                        <dd class="tabular-nums">
                            {{ formatearCentavos(carrito.totalCentavos) }}
                        </dd>
                    </div>
                    <div
                        v-if="carrito.impuestoCentavos > 0"
                        class="flex justify-between text-xs text-muted-foreground"
                    >
                        <dt>Impuestos incluidos</dt>
                        <dd class="tabular-nums">
                            {{ formatearCentavos(carrito.impuestoCentavos) }}
                        </dd>
                    </div>
                </dl>
                <div class="flex flex-col gap-2 border-t pt-4 text-sm">
                    <template v-if="carrito.cupon">
                        <div class="flex items-center justify-between gap-3">
                            <span>
                                Cupón
                                <span class="font-mono">{{
                                    carrito.cupon.codigo
                                }}</span>
                            </span>
                            <button
                                type="button"
                                class="underline underline-offset-4 hover:text-destructive"
                                @click="quitarCupon"
                            >
                                Quitar
                            </button>
                        </div>
                        <p
                            v-if="
                                !carrito.cupon.aplicado && carrito.cupon.mensaje
                            "
                            class="text-xs text-destructive"
                            role="alert"
                        >
                            {{ carrito.cupon.mensaje }}
                        </p>
                    </template>
                    <form
                        v-else
                        class="flex flex-col gap-1.5"
                        @submit.prevent="aplicarCupon"
                    >
                        <label for="codigo-cupon" class="text-muted-foreground"
                            >¿Tienes un cupón?</label
                        >
                        <div class="flex gap-2">
                            <input
                                id="codigo-cupon"
                                v-model="formCupon.codigo"
                                type="text"
                                maxlength="40"
                                autocomplete="off"
                                autocapitalize="characters"
                                class="h-10 min-w-0 flex-1 rounded-md border bg-background px-3 uppercase"
                                :aria-invalid="
                                    formCupon.errors.codigo ? 'true' : undefined
                                "
                                aria-describedby="error-cupon"
                            />
                            <button
                                type="submit"
                                class="h-10 rounded-md border px-4 font-medium hover:bg-muted disabled:opacity-60"
                                :disabled="
                                    formCupon.processing ||
                                    formCupon.codigo.trim() === ''
                                "
                            >
                                Aplicar
                            </button>
                        </div>
                        <p
                            v-if="formCupon.errors.codigo"
                            id="error-cupon"
                            class="text-xs text-destructive"
                            role="alert"
                        >
                            {{ formCupon.errors.codigo }}
                        </p>
                    </form>
                </div>
                <p class="text-xs text-muted-foreground">
                    El envío se calcula en el siguiente paso.
                </p>
                <Link
                    v-if="carrito.puedeComprar"
                    :href="checkoutUrl"
                    class="inline-flex h-11 items-center justify-center rounded-md bg-foreground px-5 text-sm font-medium text-background hover:opacity-90"
                    >Continuar con la compra</Link
                >
                <p v-else class="text-sm text-destructive">
                    Corrige los productos marcados para continuar.
                </p>
                <p v-if="requiereCuenta" class="text-xs text-muted-foreground">
                    Para comprar necesitas
                    <Link :href="login()" class="underline underline-offset-4"
                        >iniciar sesión</Link
                    >
                    o crear una cuenta; tu carrito se conserva.
                </p>
            </aside>
        </div>
    </div>
</template>
