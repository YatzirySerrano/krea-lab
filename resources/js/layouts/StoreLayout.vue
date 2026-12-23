<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BarraProgresoLectura from '@/components/marca/BarraProgresoLectura.vue';
import EncabezadoPublico from '@/components/publico/EncabezadoPublico.vue';
import PiePublico from '@/components/publico/PiePublico.vue';
import { Toaster } from '@/components/ui/sonner';
import { useSiteMotion } from '@/composables/useSiteMotion';
import { useTransicionesPagina } from '@/composables/useTransicionesPagina';
import { ESLOGAN_MARCA } from '@/lib/marca';
import { accesosPublicos } from '@/lib/navegacionPublica';
import type { DatosTienda } from '@/types/tienda';

/**
 * Layout persistente de la tienda pública (`tienda/*`).
 *
 * Las páginas ajustan su comportamiento con `setLayoutProps({...})`:
 * - `encabezadoTransparente`: la página abre con un hero oscuro a sangre.
 * - `compra`: carrito/checkout — sin Lenis, sin barra de lectura, encabezado fijo.
 * - `busquedaUrl` / `carritoUrl` / `carritoCantidad`: accesos del encabezado (null = ocultos).
 * - `eslogan`: texto del pie (por omisión el eslogan de marca).
 *
 * Si la página no fija `carritoCantidad`, se usa la prop compartida `carritoEncabezado` (middleware `CompartirCarrito`).
 *
 * Los anuncios vigentes (prop compartida `tienda.anuncios`) se muestran en una franja dentro del encabezado fijo.
 * Su altura se suma a `--altura-encabezado` en la raíz del layout para que el relleno superior, el hero
 * transparente, los `sticky` y las anclas la descuenten sin medir en el cliente (sin CLS y compatible con SSR).
 */
const props = withDefaults(
    defineProps<{
        encabezadoTransparente?: boolean;
        compra?: boolean;
        progresoLectura?: boolean;
        eslogan?: string | null;
        busquedaUrl?: string | null;
        carritoUrl?: string | null;
        carritoCantidad?: number | null;
    }>(),
    {
        encabezadoTransparente: false,
        compra: false,
        progresoLectura: true,
        eslogan: ESLOGAN_MARCA,
        busquedaUrl: accesosPublicos.busqueda,
        carritoUrl: accesosPublicos.carrito,
        carritoCantidad: null,
    },
);

const page = usePage<{
    carritoEncabezado?: { url: string; piezas: number };
    tienda?: DatosTienda;
}>();
const cantidadCarrito = computed<number | null>(
    () => props.carritoCantidad ?? page.props.carritoEncabezado?.piezas ?? null,
);

const anuncios = computed(() => page.props.tienda?.anuncios ?? []);

/** Barra del encabezado (4.5rem) + franja de anuncios (h-11 = 2.75rem) si hay anuncios. */
const estiloRaiz = computed(() =>
    anuncios.value.length > 0
        ? { '--altura-encabezado': 'calc(4.5rem + 2.75rem)' }
        : undefined,
);

const contenido = ref<HTMLElement | null>(null);

useSiteMotion(() => !props.compra);
useTransicionesPagina(contenido);
</script>

<template>
    <div
        class="flex min-h-svh flex-col bg-tienda text-tienda-texto"
        :style="estiloRaiz"
        data-area="tienda"
    >
        <a
            href="#contenido"
            class="fixed top-2 left-2 z-[60] -translate-y-24 rounded-md bg-turquesa px-4 py-3 text-sm font-medium text-marino outline-none focus-visible:translate-y-0 focus-visible:ring-2 focus-visible:ring-marino"
            >Saltar al contenido</a
        >

        <BarraProgresoLectura v-if="progresoLectura && !compra" />

        <EncabezadoPublico
            :transparente="encabezadoTransparente"
            :compra="compra"
            :busqueda-url="busquedaUrl"
            :carrito-url="carritoUrl"
            :carrito-cantidad="cantidadCarrito"
            :anuncios="anuncios"
        />

        <main
            id="contenido"
            ref="contenido"
            tabindex="-1"
            class="flex flex-1 flex-col outline-none"
            :class="encabezadoTransparente ? '' : 'pt-(--altura-encabezado)'"
        >
            <slot />
        </main>

        <PiePublico :eslogan="eslogan" />
        <Toaster position="bottom-center" />
    </div>
</template>
