<script setup lang="ts">
import { setLayoutProps } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import BrandMark from '@/components/BrandMark.vue';
import AvisosPagina from '@/components/contenido/AvisosPagina.vue';
import BotonMagnetico from '@/components/marca/BotonMagnetico.vue';
import CapasImpresion from '@/components/marca/CapasImpresion.vue';
import RenderizadorSecciones from '@/components/marca/RenderizadorSecciones.vue';
import MetaSeo from '@/components/tienda/MetaSeo';
import { ESLOGAN_MARCA } from '@/lib/marca';
import { catalogo } from '@/routes/tienda';
import type { PropsInicio } from '@/types/tienda';

/**
 * Inicio desde el CMS (`PaginaContenido` publicada de tipo inicio), con el renderizador editorial.
 * Si abre con un hero, el encabezado empieza transparente sobre él.
 *
 * Sin portada publicada (sin secciones): portada de marca con el logotipo oficial, el eslogan de marca y el
 * acceso al catálogo; ningún texto comercial inventado.
 */
const props = defineProps<PropsInicio>();

const eslogan = ESLOGAN_MARCA;
const sinPortada = props.pagina.secciones.length === 0;
const abreConHero = sinPortada || props.pagina.secciones[0]?.tipo === 'hero';

setLayoutProps({ encabezadoTransparente: abreConHero });
</script>

<template>
    <div class="flex flex-1 flex-col">
        <MetaSeo :seo="pagina.seo" />
        <AvisosPagina
            :vista-previa="vistaPrevia"
            :pendiente-aprobacion="pagina.pendienteAprobacion"
        />

        <RenderizadorSecciones
            v-if="pagina.secciones.length > 0"
            :secciones="pagina.secciones"
        />

        <section
            v-else
            class="superficie-marino flex min-h-svh flex-col justify-end bg-marino-profundo! pt-(--altura-encabezado)"
            aria-labelledby="portada-marca-titulo"
            data-portada-marca
        >
            <div
                class="contenedor-tienda grid flex-1 content-center gap-10 py-20 lg:grid-cols-12 lg:gap-6"
            >
                <div class="flex flex-col gap-8 lg:col-span-7">
                    <h1 id="portada-marca-titulo" class="sr-only">
                        {{ pagina.titulo }}
                    </h1>
                    <BrandMark :placa="false" tamano="xl" prioridad alt="" />
                    <p
                        v-if="eslogan"
                        class="font-sans text-[clamp(1.25rem,1rem+1vw,1.75rem)] font-light tracking-wide text-sup-texto-2"
                    >
                        {{ eslogan }}
                    </p>
                </div>
                <div class="flex lg:col-span-4 lg:col-start-9 lg:justify-end">
                    <BotonMagnetico :href="catalogo().url">
                        Ver catálogo
                        <ArrowRight class="size-4" aria-hidden="true" />
                    </BotonMagnetico>
                </div>
            </div>
            <div class="contenedor-tienda pb-10" aria-hidden="true">
                <CapasImpresion :capas="4" :grosor="4" />
            </div>
        </section>
    </div>
</template>
