<script setup lang="ts">
import { setLayoutProps } from '@inertiajs/vue3';
import AvisosPagina from '@/components/contenido/AvisosPagina.vue';
import RenderizadorSecciones from '@/components/marca/RenderizadorSecciones.vue';
import MetaSeo from '@/components/tienda/MetaSeo';
import EstadoVacioTienda from '@/components/tienda/EstadoVacioTienda.vue';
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
        <AvisosPagina
            :vista-previa="vistaPrevia"
            :pendiente-aprobacion="pagina.pendienteAprobacion"
        />

        <header
            v-if="!tieneHero"
            class="contenedor-tienda flex w-full flex-col gap-4 pt-8 lg:pt-12"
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

        <RenderizadorSecciones
            v-if="pagina.secciones.length > 0"
            :secciones="pagina.secciones"
        />
        <div v-else class="contenedor-tienda w-full pt-8 pb-20">
            <EstadoVacioTienda
                titulo="Contenido pendiente de publicar"
                descripcion="Esta página todavía no tiene contenido publicado."
            />
        </div>
    </div>
</template>
