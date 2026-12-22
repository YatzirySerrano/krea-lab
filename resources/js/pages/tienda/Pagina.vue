<script setup lang="ts">
import { setLayoutProps } from '@inertiajs/vue3';
import AvisosPagina from '@/components/contenido/AvisosPagina.vue';
import RenderizadorSecciones from '@/components/marca/RenderizadorSecciones.vue';
import BarraTienda from '@/components/tienda/BarraTienda.vue';
import MetaSeo from '@/components/tienda/MetaSeo';
import Migas from '@/components/tienda/Migas.vue';
import { formatearFecha } from '@/lib/tienda';
import type { PropsPagina } from '@/types/tienda';

/**
 * Páginas de servicio, institucionales y legales del CMS.
 */
const props = defineProps<PropsPagina>();

const tieneHero = props.pagina.secciones[0]?.tipo === 'hero';

setLayoutProps({ encabezadoTransparente: tieneHero });
</script>

<template>
    <div class="flex flex-1 flex-col">
        <MetaSeo :seo="pagina.seo" />
        <BarraTienda v-if="!tieneHero" />
        <AvisosPagina
            :vista-previa="vistaPrevia"
            :pendiente-aprobacion="pagina.pendienteAprobacion"
        />

        <header
            v-if="!tieneHero"
            class="contenedor-tienda flex w-full flex-col gap-4 pt-10"
        >
            <Migas :migas="migas" />
            <h1 class="titular text-seccion">
                {{ pagina.titulo }}
            </h1>
            <p
                v-if="pagina.actualizadaEn"
                class="text-xs text-muted-foreground"
            >
                Actualizada el {{ formatearFecha(pagina.actualizadaEn) }}
            </p>
        </header>

        <RenderizadorSecciones :secciones="pagina.secciones" />
    </div>
</template>
