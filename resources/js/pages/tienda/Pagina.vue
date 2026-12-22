<script setup lang="ts">
import { computed } from 'vue';
import AvisosPagina from '@/components/contenido/AvisosPagina.vue';
import SeccionesBasicas from '@/components/contenido/SeccionesBasicas.vue';
import BarraTienda from '@/components/tienda/BarraTienda.vue';
import MetaSeo from '@/components/tienda/MetaSeo';
import Migas from '@/components/tienda/Migas.vue';
import { formatearFecha } from '@/lib/tienda';
import type { PropsPagina } from '@/types/tienda';

/**
 * Páginas de servicio, institucionales y legales del CMS.
 */
const props = defineProps<PropsPagina>();

const tieneHero = computed(() => props.pagina.secciones[0]?.tipo === 'hero');
</script>

<template>
    <div class="flex flex-1 flex-col">
        <MetaSeo :seo="pagina.seo" />
        <BarraTienda />
        <AvisosPagina
            :vista-previa="vistaPrevia"
            :pendiente-aprobacion="pagina.pendienteAprobacion"
        />

        <header
            v-if="!tieneHero"
            class="mx-auto flex w-full max-w-6xl flex-col gap-4 px-4 pt-10 sm:px-6"
        >
            <Migas :migas="migas" />
            <h1 class="text-3xl font-semibold tracking-tight sm:text-5xl">
                {{ pagina.titulo }}
            </h1>
            <p
                v-if="pagina.actualizadaEn"
                class="text-xs text-muted-foreground"
            >
                Actualizada el {{ formatearFecha(pagina.actualizadaEn) }}
            </p>
        </header>

        <SeccionesBasicas :secciones="pagina.secciones" />
    </div>
</template>
