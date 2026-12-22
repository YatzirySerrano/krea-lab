<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AvisosPagina from '@/components/contenido/AvisosPagina.vue';
import SeccionesBasicas from '@/components/contenido/SeccionesBasicas.vue';
import BarraTienda from '@/components/tienda/BarraTienda.vue';
import MetaSeo from '@/components/tienda/MetaSeo';
import { catalogo } from '@/routes/tienda';
import type { PropsInicio } from '@/types/tienda';

/**
 * Inicio desde el CMS (`PaginaContenido` publicada de tipo inicio).
 * El agente líder sustituirá `SeccionesBasicas` por el `RenderizadorSecciones` editorial.
 */
defineProps<PropsInicio>();
</script>

<template>
    <div class="flex flex-1 flex-col">
        <MetaSeo :seo="pagina.seo" />
        <BarraTienda />
        <AvisosPagina
            :vista-previa="vistaPrevia"
            :pendiente-aprobacion="pagina.pendienteAprobacion"
        />

        <SeccionesBasicas
            v-if="pagina.secciones.length > 0"
            :secciones="pagina.secciones"
        />

        <section
            v-else
            class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-24 sm:px-6"
        >
            <h1 class="text-4xl font-semibold tracking-tight sm:text-6xl">
                {{ pagina.titulo }}
            </h1>
            <Link
                :href="catalogo()"
                class="inline-flex h-10 w-fit items-center rounded-md border px-4 text-sm font-medium hover:bg-accent"
                >Ver catálogo</Link
            >
        </section>
    </div>
</template>
