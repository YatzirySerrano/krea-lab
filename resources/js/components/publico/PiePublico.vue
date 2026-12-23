<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowUpRight } from '@lucide/vue';
import { computed } from 'vue';
import BrandMark from '@/components/BrandMark.vue';
import { esEnlaceExterno } from '@/components/marca/formato';
import { construirNavegacionPublica } from '@/lib/navegacionPublica';
import type { ElementoNavegacionPublica } from '@/lib/navegacionPublica';

/**
 * Pie público (tienda, portal y errores) sobre marino profundo.
 *
 * Todo llega del ERP: `tienda.pie` (descripción, columnas de enlaces a páginas publicadas, contacto, horario y
 * leyenda), `tienda.contacto` y `tienda.redes`; `empresa` es el respaldo de nombre y contacto. Lo que no está
 * configurado no se muestra (nunca datos inventados). Sin columnas administradas (portal o páginas de error sin
 * props de la tienda) se usa la navegación base. El logotipo se usa tal cual (`BrandMark`).
 */
const props = withDefaults(
    defineProps<{
        eslogan?: string | null;
        /** Respaldo cuando no hay columnas administradas. */
        elementos?: ElementoNavegacionPublica[] | null;
    }>(),
    { eslogan: null, elementos: null },
);

const page = usePage();
const empresa = computed(() => page.props.empresa ?? null);
const tienda = computed(() => page.props.tienda ?? null);
const pie = computed(() => tienda.value?.pie ?? null);
const nombre = computed(() => empresa.value?.nombre ?? 'KREA LAB');

const columnas = computed(() => {
    const administradas = (pie.value?.columnas ?? []).filter(
        (columna) => columna.enlaces.length > 0,
    );

    if (administradas.length > 0) {
        return administradas;
    }

    const base = props.elementos ?? construirNavegacionPublica(null);

    return [
        {
            titulo: 'Tienda',
            enlaces: base.map((elemento) => ({
                texto: elemento.titulo,
                url: elemento.href,
            })),
        },
    ];
});

const correo = computed(
    () => pie.value?.correo ?? empresa.value?.correo ?? null,
);
const telefono = computed(
    () => pie.value?.telefono ?? empresa.value?.telefono ?? null,
);
const horario = computed(
    () => pie.value?.horario ?? empresa.value?.horario ?? null,
);
const whatsapp = computed(() => tienda.value?.contacto.whatsapp ?? null);
const direccion = computed(() => tienda.value?.contacto.direccion ?? null);
const mapa = computed(() => tienda.value?.contacto.mapa ?? null);
const redes = computed(() => tienda.value?.redes ?? []);

const hayContacto = computed(() =>
    Boolean(correo.value || telefono.value || whatsapp.value),
);
const hayUbicacion = computed(() => Boolean(horario.value || direccion.value));

const NOMBRES_RED: Record<string, string> = {
    instagram: 'Instagram',
    facebook: 'Facebook',
    tiktok: 'TikTok',
    youtube: 'YouTube',
    x: 'X',
    twitter: 'X',
    linkedin: 'LinkedIn',
    pinterest: 'Pinterest',
    whatsapp: 'WhatsApp',
};

function nombreRed(red: string): string {
    return (
        NOMBRES_RED[red.toLowerCase()] ??
        red.charAt(0).toUpperCase() + red.slice(1)
    );
}

function enlaceWhatsapp(numero: string): string {
    return `https://wa.me/${numero.replace(/\D+/g, '')}`;
}

const anio = new Date().getFullYear();

const claseEnlace =
    'inline-flex min-h-11 items-center text-sm text-sup-texto-2 transition-colors duration-(--duracion-micro) outline-none hover:text-sup-texto focus-visible:text-sup-acento focus-visible:underline lg:min-h-9';
const claseTituloColumna = 'pb-3 text-tecnico font-medium text-sup-texto';
</script>

<template>
    <footer
        class="superficie-marino border-t border-sup-borde bg-marino-profundo!"
        data-pie-publico
    >
        <div class="contenedor-tienda">
            <div class="grid gap-12 py-16 lg:grid-cols-12 lg:gap-6 lg:py-24">
                <div class="flex flex-col gap-6 lg:col-span-4">
                    <BrandMark :placa="false" tamano="lg" />
                    <p
                        v-if="eslogan"
                        class="font-sans text-lg font-light tracking-wide text-sup-texto-2"
                    >
                        {{ eslogan }}
                    </p>
                    <p
                        v-if="pie?.descripcion"
                        class="max-w-sm text-sm leading-relaxed whitespace-pre-line text-sup-texto-2"
                    >
                        {{ pie.descripcion }}
                    </p>
                </div>

                <nav
                    aria-label="Pie de página"
                    class="grid grid-cols-2 gap-x-6 gap-y-10 sm:grid-cols-3 lg:col-span-7 lg:col-start-6"
                    :class="columnas.length >= 4 ? 'lg:grid-cols-4' : ''"
                >
                    <div
                        v-for="columna in columnas"
                        :key="columna.titulo"
                        class="flex flex-col"
                    >
                        <h2 :class="claseTituloColumna">
                            {{ columna.titulo }}
                        </h2>
                        <ul
                            class="flex flex-col border-t border-sup-borde pt-2"
                        >
                            <li
                                v-for="enlace in columna.enlaces"
                                :key="enlace.url"
                            >
                                <a
                                    v-if="esEnlaceExterno(enlace.url)"
                                    :href="enlace.url"
                                    rel="noopener"
                                    :class="claseEnlace"
                                    >{{ enlace.texto }}</a
                                >
                                <Link
                                    v-else
                                    :href="enlace.url"
                                    :class="claseEnlace"
                                    >{{ enlace.texto }}</Link
                                >
                            </li>
                        </ul>
                    </div>
                </nav>
            </div>

            <div
                v-if="hayContacto || hayUbicacion || redes.length"
                class="grid gap-10 border-t border-sup-borde py-10 sm:grid-cols-2 lg:grid-cols-12 lg:gap-6"
                data-pie-contacto
            >
                <address
                    v-if="hayContacto"
                    class="flex flex-col not-italic lg:col-span-4"
                >
                    <h2 :class="claseTituloColumna">Contacto</h2>
                    <a
                        v-if="correo"
                        :href="`mailto:${correo}`"
                        :class="claseEnlace"
                        class="break-all"
                        >{{ correo }}</a
                    >
                    <a
                        v-if="telefono"
                        :href="`tel:${telefono.replace(/\s+/g, '')}`"
                        :class="claseEnlace"
                        data-numerico
                        >{{ telefono }}</a
                    >
                    <a
                        v-if="whatsapp"
                        :href="enlaceWhatsapp(whatsapp)"
                        rel="noopener"
                        :class="claseEnlace"
                        data-numerico
                        >WhatsApp {{ whatsapp }}</a
                    >
                </address>

                <div
                    v-if="hayUbicacion"
                    class="flex flex-col gap-3 text-sm text-sup-texto-2 lg:col-span-4"
                >
                    <h2 :class="claseTituloColumna" class="pb-0">
                        Horario y ubicación
                    </h2>
                    <p v-if="horario" class="whitespace-pre-line">
                        {{ horario }}
                    </p>
                    <p v-if="direccion" class="whitespace-pre-line">
                        {{ direccion }}
                    </p>
                    <a
                        v-if="mapa"
                        :href="mapa"
                        rel="noopener"
                        :class="claseEnlace"
                        class="gap-1"
                        >Ver mapa
                        <ArrowUpRight class="size-4" aria-hidden="true"
                    /></a>
                </div>

                <div v-if="redes.length" class="flex flex-col lg:col-span-4">
                    <h2 :class="claseTituloColumna">Redes</h2>
                    <ul class="flex flex-wrap gap-x-6">
                        <li v-for="red in redes" :key="red.url">
                            <a
                                :href="red.url"
                                rel="noopener"
                                :class="claseEnlace"
                                class="gap-1"
                                >{{ nombreRed(red.red) }}
                                <ArrowUpRight
                                    class="size-3.5"
                                    aria-hidden="true"
                            /></a>
                        </li>
                    </ul>
                </div>
            </div>

            <div
                class="flex flex-col gap-3 border-t border-sup-borde py-6 text-xs text-sup-texto-2 md:flex-row md:items-start md:justify-between md:gap-10"
            >
                <p
                    v-if="pie?.leyenda"
                    class="max-w-3xl leading-relaxed whitespace-pre-line"
                >
                    {{ pie.leyenda }}
                </p>
                <p class="shrink-0" data-numerico>© {{ anio }} {{ nombre }}</p>
            </div>
        </div>
    </footer>
</template>
