<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import BrandMark from '@/components/BrandMark.vue';
import { navegacionPublica } from '@/lib/navegacionPublica';
import type { ElementoNavegacionPublica } from '@/lib/navegacionPublica';

/**
 * Pie público (tienda y portal) sobre marino. Solo muestra los datos públicos de
 * `empresa` que estén configurados en el ERP; el eslogan llega por prop.
 */
withDefaults(
    defineProps<{
        eslogan?: string | null;
        elementos?: ElementoNavegacionPublica[];
    }>(),
    {
        eslogan: null,
        elementos: () => navegacionPublica,
    },
);

const page = usePage();
const empresa = computed(() => page.props.empresa);
const nombre = computed(() => empresa.value?.nombre ?? 'KREA LAB');
const hayContacto = computed(() =>
    Boolean(
        empresa.value?.telefono ||
        empresa.value?.correo ||
        empresa.value?.horario,
    ),
);
const anio = new Date().getFullYear();
</script>

<template>
    <footer class="superficie-marino border-t border-sup-borde">
        <div
            class="contenedor-tienda grid gap-10 py-14 md:grid-cols-12 md:gap-6 lg:py-20"
        >
            <div class="flex flex-col gap-5 md:col-span-5">
                <BrandMark :placa="false" tamano="lg" />
                <p
                    v-if="eslogan"
                    class="font-sans text-lg font-light tracking-wide text-sup-texto-2"
                >
                    {{ eslogan }}
                </p>
            </div>

            <nav
                v-if="elementos.length"
                aria-label="Pie de página"
                class="md:col-span-3"
            >
                <ul class="flex flex-col">
                    <li v-for="elemento in elementos" :key="elemento.href">
                        <Link
                            :href="elemento.href"
                            class="inline-flex min-h-11 items-center text-sm text-sup-texto-2 outline-none hover:text-sup-texto focus-visible:text-sup-acento focus-visible:underline"
                            >{{ elemento.titulo }}</Link
                        >
                    </li>
                </ul>
            </nav>

            <address
                v-if="hayContacto && empresa"
                class="flex flex-col gap-1 text-sm text-sup-texto-2 not-italic md:col-span-4"
            >
                <a
                    v-if="empresa.telefono"
                    :href="`tel:${empresa.telefono.replace(/\s+/g, '')}`"
                    class="inline-flex min-h-11 items-center outline-none hover:text-sup-texto focus-visible:text-sup-acento focus-visible:underline"
                    data-numerico
                    >{{ empresa.telefono }}</a
                >
                <a
                    v-if="empresa.correo"
                    :href="`mailto:${empresa.correo}`"
                    class="inline-flex min-h-11 items-center break-all outline-none hover:text-sup-texto focus-visible:text-sup-acento focus-visible:underline"
                    >{{ empresa.correo }}</a
                >
                <span v-if="empresa.horario" class="pt-2 whitespace-pre-line">{{
                    empresa.horario
                }}</span>
            </address>
        </div>
        <div class="contenedor-tienda border-t border-sup-borde py-6">
            <p class="text-xs text-sup-texto-2" data-numerico>
                © {{ anio }} {{ nombre }}
            </p>
        </div>
    </footer>
</template>
