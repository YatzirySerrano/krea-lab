<script setup lang="ts">
import { Head, Link, useHttp, usePage } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import { resumen as resumenCompras } from '@/routes/cuenta/compras';
import { index as direccionesIndex } from '@/routes/cuenta/direcciones';
import { index as pagosIndex } from '@/routes/cuenta/pagos';
import { index as pedidosIndex } from '@/routes/cuenta/pedidos';
import { edit as editarPerfil } from '@/routes/profile';
import { edit as editarSeguridad } from '@/routes/security';
import type { PedidoResumenCliente } from '@/types/tiendaEnLinea';

type ResumenCompras = {
    pedidosActivos: number;
    referenciasPendientes: number;
    ultimoPedido: PedidoResumenCliente | null;
};

const page = usePage();
const usuario = computed(() => page.props.auth.user);
const primerNombre = computed(
    () => usuario.value?.name.trim().split(/\s+/)[0] ?? '',
);
const correoVerificado = computed(() =>
    Boolean(usuario.value?.email_verified_at),
);
const dosFactores = computed(() =>
    Boolean(usuario.value?.two_factor_confirmed_at),
);

/** Resumen real de compras (pedidos y referencias), consultado sin recargar la página. */
const http = useHttp<Record<string, never>, ResumenCompras>({});
const compras = ref<ResumenCompras | null>(null);
const errorCompras = ref(false);

onMounted(async () => {
    try {
        compras.value = await http.get(resumenCompras().url);
    } catch {
        errorCompras.value = true;
    }
});

const accesosCompras = computed(() => [
    {
        titulo: 'Mis pedidos',
        detalle:
            compras.value && compras.value.pedidosActivos > 0
                ? `${compras.value.pedidosActivos} en curso`
                : 'Estado de pago, fabricación y envío',
        href: pedidosIndex().url,
    },
    {
        titulo: 'Mis pagos',
        detalle:
            compras.value && compras.value.referenciasPendientes > 0
                ? `${compras.value.referenciasPendientes} referencia(s) por pagar`
                : 'Pagos y referencias',
        href: pagosIndex().url,
    },
    {
        titulo: 'Mis direcciones',
        detalle: 'Direcciones de entrega',
        href: direccionesIndex().url,
    },
]);
</script>

<template>
    <Head title="Mi cuenta" />

    <div class="flex flex-col gap-8">
        <header class="space-y-1">
            <h1 class="font-display text-3xl font-semibold tracking-tight">
                {{ primerNombre ? `Hola, ${primerNombre}` : 'Mi cuenta' }}
            </h1>
            <p class="text-sm text-muted-foreground">
                Consulta tus compras y administra tus datos y la seguridad de tu
                cuenta.
            </p>
        </header>

        <section
            class="rounded-md border bg-surface"
            aria-labelledby="estado-cuenta"
        >
            <h2
                id="estado-cuenta"
                class="border-b px-4 py-2.5 text-sm font-medium"
            >
                Estado de la cuenta
            </h2>
            <dl class="divide-y text-sm">
                <div class="flex items-center justify-between gap-3 px-4 py-3">
                    <dt class="text-muted-foreground">Correo electrónico</dt>
                    <dd class="flex flex-col items-end gap-0.5 text-right">
                        <span class="break-all">{{ usuario?.email }}</span>
                        <IndicadorEstado
                            :etiqueta="
                                correoVerificado
                                    ? 'Verificado'
                                    : 'Sin verificar'
                            "
                            :tono="correoVerificado ? 'exito' : 'advertencia'"
                        />
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-3 px-4 py-3">
                    <dt class="text-muted-foreground">
                        Verificación en dos pasos
                    </dt>
                    <dd>
                        <IndicadorEstado
                            :etiqueta="dosFactores ? 'Activa' : 'Desactivada'"
                            :tono="dosFactores ? 'exito' : 'neutro'"
                        />
                    </dd>
                </div>
            </dl>
        </section>

        <section aria-labelledby="compras-cuenta" class="flex flex-col gap-3">
            <h2 id="compras-cuenta" class="text-sm font-medium">Compras</h2>
            <div
                v-if="compras === null && !errorCompras"
                role="status"
                class="h-16 animate-pulse rounded-md border bg-surface motion-reduce:animate-none"
            >
                <span class="sr-only">Cargando el resumen de compras…</span>
            </div>
            <Link
                v-else-if="compras?.ultimoPedido"
                :href="compras.ultimoPedido.url"
                class="flex flex-wrap items-center justify-between gap-2 rounded-md border bg-surface px-4 py-3 text-sm hover:bg-accent/60 focus-visible:bg-accent/60"
            >
                <span>
                    <span class="block font-medium"
                        >Último pedido {{ compras.ultimoPedido.folio }}</span
                    >
                    <span class="block text-muted-foreground"
                        >{{ compras.ultimoPedido.estado.etiqueta }} · Pago:
                        {{ compras.ultimoPedido.estadoPago.etiqueta }}</span
                    >
                </span>
                <span class="font-medium tabular-nums">{{
                    formatearCentavos(compras.ultimoPedido.totalCentavos)
                }}</span>
            </Link>
            <p
                v-else-if="errorCompras"
                role="status"
                class="text-sm text-muted-foreground"
            >
                No pudimos cargar el resumen de compras. Recarga la página para
                intentarlo de nuevo.
            </p>
            <ul class="divide-y rounded-md border bg-surface">
                <li v-for="acceso in accesosCompras" :key="acceso.href">
                    <Link
                        :href="acceso.href"
                        class="group flex items-center justify-between gap-3 px-4 py-3 text-sm transition-colors duration-(--duracion-rapida) outline-none hover:bg-accent/60 focus-visible:bg-accent/60"
                    >
                        <span>
                            <span class="block font-medium">{{
                                acceso.titulo
                            }}</span>
                            <span class="block text-muted-foreground">{{
                                acceso.detalle
                            }}</span>
                        </span>
                        <ArrowRight
                            class="size-4 text-muted-foreground transition-transform duration-(--duracion-rapida) group-hover:translate-x-0.5"
                        />
                    </Link>
                </li>
            </ul>
        </section>

        <section aria-labelledby="accesos-cuenta">
            <h2 id="accesos-cuenta" class="sr-only">Accesos</h2>
            <ul class="divide-y rounded-md border bg-surface">
                <li>
                    <Link
                        :href="editarPerfil()"
                        class="group flex items-center justify-between gap-3 px-4 py-3 text-sm transition-colors duration-(--duracion-rapida) outline-none hover:bg-accent/60 focus-visible:bg-accent/60"
                    >
                        <span>
                            <span class="block font-medium">Perfil</span>
                            <span class="block text-muted-foreground"
                                >Nombre y correo electrónico</span
                            >
                        </span>
                        <ArrowRight
                            class="size-4 text-muted-foreground transition-transform duration-(--duracion-rapida) group-hover:translate-x-0.5"
                        />
                    </Link>
                </li>
                <li>
                    <Link
                        :href="editarSeguridad()"
                        class="group flex items-center justify-between gap-3 px-4 py-3 text-sm transition-colors duration-(--duracion-rapida) outline-none hover:bg-accent/60 focus-visible:bg-accent/60"
                    >
                        <span>
                            <span class="block font-medium">Seguridad</span>
                            <span class="block text-muted-foreground"
                                >Contraseña, llaves de acceso y verificación en
                                dos pasos</span
                            >
                        </span>
                        <ArrowRight
                            class="size-4 text-muted-foreground transition-transform duration-(--duracion-rapida) group-hover:translate-x-0.5"
                        />
                    </Link>
                </li>
            </ul>
        </section>
    </div>
</template>
