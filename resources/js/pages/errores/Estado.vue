<script setup lang="ts">
import { Head, Link, setLayoutProps, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { home, login } from '@/routes';
import { catalogo } from '@/routes/tienda';

/**
 * Página de error con la marca (403, 404, 419, 429, 500 y 503), servida por `App\Support\PaginasError`.
 * Usa `StoreLayout` (encabezado y pie públicos) sin barra de lectura ni Lenis. 500 y 503 llegan sin
 * datos compartidos: el encabezado y el pie toleran que falten `auth`, `empresa` y `tienda`.
 * Solo textos de interfaz; nada comercial.
 */
const props = defineProps<{
    estado: number;
    referencia: string | null;
}>();

setLayoutProps({ progresoLectura: false, compra: true });

type Mensaje = { titulo: string; descripcion: string };

const mensajes: Record<number, Mensaje> = {
    403: {
        titulo: 'No tienes acceso a esta página',
        descripcion:
            'Tu cuenta no tiene permiso para ver este contenido. Si crees que es un error, contacta a quien administra tu acceso.',
    },
    404: {
        titulo: 'No encontramos esta página',
        descripcion:
            'La dirección no existe o el contenido ya no está publicado. Revisa el enlace o vuelve al inicio.',
    },
    419: {
        titulo: 'La página caducó',
        descripcion:
            'Por seguridad, la sesión de esta página expiró. Recárgala e inténtalo de nuevo.',
    },
    429: {
        titulo: 'Demasiadas solicitudes',
        descripcion:
            'Recibimos muchas solicitudes seguidas desde tu conexión. Espera un momento antes de volver a intentarlo.',
    },
    500: {
        titulo: 'Algo salió mal',
        descripcion:
            'Ocurrió un error inesperado y no pudimos completar la solicitud. Inténtalo de nuevo en unos minutos.',
    },
    503: {
        titulo: 'Sitio en mantenimiento',
        descripcion:
            'Estamos haciendo ajustes en el sitio. Vuelve a intentarlo en unos minutos.',
    },
};

const mensaje = computed<Mensaje>(
    () => mensajes[props.estado] ?? (mensajes[500] as Mensaje),
);

const page = usePage();
const sinSesion = computed(
    () => props.estado === 403 && !page.props.auth?.user,
);
const puedeRecargar = computed(() =>
    [419, 429, 500, 503].includes(props.estado),
);

function recargar(): void {
    window.location.reload();
}

const claseBotonPrimario =
    'inline-flex h-11 items-center rounded-md bg-primary px-5 text-sm font-medium text-primary-foreground outline-none hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2';
const claseBotonSecundario =
    'inline-flex h-11 items-center rounded-md border border-input px-5 text-sm font-medium outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring';
</script>

<template>
    <section
        class="contenedor-tienda grid w-full flex-1 content-center gap-10 py-20 lg:grid-cols-12 lg:py-28"
        :data-estado-error="estado"
        aria-labelledby="titulo-error"
    >
        <Head :title="mensaje.titulo">
            <meta name="robots" content="noindex" />
        </Head>
        <p
            class="font-mono text-tecnico tracking-wide text-muted-foreground lg:col-span-3"
            data-numerico
        >
            Error {{ estado }}
        </p>
        <div
            class="flex flex-col gap-6 border-t border-sup-borde pt-8 lg:col-span-8 lg:border-t-0 lg:border-l lg:pt-0 lg:pl-10"
        >
            <h1 id="titulo-error" class="titular text-seccion">
                {{ mensaje.titulo }}
            </h1>
            <p class="max-w-xl text-comercial text-muted-foreground">
                {{ mensaje.descripcion }}
            </p>
            <p
                v-if="referencia"
                class="font-mono text-xs break-all text-muted-foreground"
            >
                Referencia: {{ referencia }}
            </p>
            <div class="flex flex-wrap gap-3">
                <button
                    v-if="puedeRecargar"
                    type="button"
                    :class="claseBotonPrimario"
                    @click="recargar"
                >
                    Volver a intentar
                </button>
                <Link
                    v-else-if="sinSesion"
                    :href="login()"
                    :class="claseBotonPrimario"
                    >Iniciar sesión</Link
                >
                <Link
                    :href="home()"
                    :class="
                        puedeRecargar || sinSesion
                            ? claseBotonSecundario
                            : claseBotonPrimario
                    "
                    >Ir al inicio</Link
                >
                <Link
                    v-if="estado === 404"
                    :href="catalogo()"
                    prefetch
                    :class="claseBotonSecundario"
                    >Ver catálogo</Link
                >
            </div>
        </div>
    </section>
</template>
