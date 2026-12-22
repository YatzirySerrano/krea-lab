<script setup lang="ts">
import { Link, setLayoutProps } from '@inertiajs/vue3';
import AvisosPagina from '@/components/contenido/AvisosPagina.vue';
import RenderizadorSecciones from '@/components/marca/RenderizadorSecciones.vue';
import BarraTienda from '@/components/tienda/BarraTienda.vue';
import MetaSeo from '@/components/tienda/MetaSeo';
import { catalogo } from '@/routes/tienda';
import type { PropsInicio } from '@/types/tienda';

/**
 * Inicio desde el CMS (`PaginaContenido` publicada de tipo inicio), con el renderizador editorial.
 * Si abre con un hero, el encabezado empieza transparente sobre él.
 */
const props = defineProps<PropsInicio>();

const abreConHero = props.pagina.secciones[0]?.tipo === 'hero';

setLayoutProps({ encabezadoTransparente: abreConHero });
</script>

<template>
    <div class="flex flex-1 flex-col">
        <MetaSeo :seo="pagina.seo" />
        <BarraTienda v-if="!abreConHero" />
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
            class="contenedor-tienda flex w-full flex-col gap-6 py-24"
        >
            <h1 class="titular text-seccion">
                {{ pagina.titulo }}
            </h1>
            <Link
                :href="catalogo()"
                class="inline-flex h-11 w-fit items-center rounded-full bg-marino px-6 text-comercial font-medium text-crema transition-colors duration-200 hover:bg-marino-profundo focus-visible:ring-2 focus-visible:ring-verde-profundo focus-visible:ring-offset-2 focus-visible:outline-none"
                >Ver catálogo</Link
            >
        </section>
    </div>
</template>
