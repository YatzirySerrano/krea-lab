<script setup lang="ts">
import { computed } from 'vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import type { SeccionTextoLargo } from '@/types/contenido';

/**
 * Texto largo (páginas institucionales y legales).
 *
 * `datos.html` llega convertido desde Markdown restringido y SANITIZADO por el
 * servidor. Este es el ÚNICO lugar de la tienda donde se permite `v-html`.
 */
const props = defineProps<{ seccion: SeccionTextoLargo }>();

const tituloId = computed(() =>
    props.seccion.datos.titulo ? `seccion-${props.seccion.id}-titulo` : null,
);
</script>

<template>
    <EnvolturaSeccion :seccion="seccion" :titulo-id="tituloId">
        <div
            class="contenedor-tienda grid gap-10 py-16 lg:grid-cols-12 lg:py-24"
        >
            <h2
                v-if="seccion.datos.titulo"
                :id="tituloId ?? undefined"
                class="titular text-subtitulo lg:col-span-4"
            >
                {{ seccion.datos.titulo }}
            </h2>
            <!-- eslint-disable-next-line vue/no-v-html -- HTML sanitizado en el servidor (contrato CMS). -->
            <div
                class="prosa-editorial lg:col-span-7"
                :class="
                    seccion.datos.titulo ? 'lg:col-start-6' : 'lg:col-start-3'
                "
                v-html="seccion.datos.html"
            />
        </div>
    </EnvolturaSeccion>
</template>
