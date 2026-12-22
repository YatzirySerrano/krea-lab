<script setup lang="ts">
import CapasImpresion from '@/components/marca/CapasImpresion.vue';
import HeroFabricacion from '@/components/marca/HeroFabricacion.vue';
import IndiceLineas from '@/components/marca/IndiceLineas.vue';
import ManifiestoAnimado from '@/components/marca/ManifiestoAnimado.vue';
import MarqueeEditorial from '@/components/marca/MarqueeEditorial.vue';
import ProcesoFabricacion from '@/components/marca/ProcesoFabricacion.vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import SeccionColecciones from '@/components/marca/secciones/SeccionColecciones.vue';
import SeccionLlamado from '@/components/marca/secciones/SeccionLlamado.vue';
import SeccionPreguntas from '@/components/marca/secciones/SeccionPreguntas.vue';
import SeccionProductos from '@/components/marca/secciones/SeccionProductos.vue';
import SeccionTextoLargo from '@/components/marca/secciones/SeccionTextoLargo.vue';
import SeccionTextoMedio from '@/components/marca/secciones/SeccionTextoMedio.vue';
import type { SeccionContenido } from '@/types/contenido';

/**
 * Renderiza las secciones de una página del CMS en orden, cada tipo con su
 * componente. Un tipo desconocido se omite (nunca rompe la página).
 *
 * @example <RenderizadorSecciones :secciones="pagina.secciones" />
 */
defineProps<{ secciones: SeccionContenido[] }>();
</script>

<template>
    <div class="flex flex-col" data-renderizador-secciones>
        <template v-for="seccion in secciones" :key="seccion.id">
            <HeroFabricacion
                v-if="seccion.tipo === 'hero'"
                :seccion="seccion"
            />
            <ManifiestoAnimado
                v-else-if="seccion.tipo === 'manifiesto'"
                :seccion="seccion"
            />
            <IndiceLineas
                v-else-if="seccion.tipo === 'indice_lineas'"
                :seccion="seccion"
            />
            <MarqueeEditorial
                v-else-if="seccion.tipo === 'marquee'"
                :seccion="seccion"
            />
            <ProcesoFabricacion
                v-else-if="seccion.tipo === 'proceso'"
                :seccion="seccion"
            />
            <SeccionProductos
                v-else-if="seccion.tipo === 'productos'"
                :seccion="seccion"
            />
            <SeccionColecciones
                v-else-if="seccion.tipo === 'colecciones'"
                :seccion="seccion"
            />
            <SeccionTextoMedio
                v-else-if="seccion.tipo === 'texto_medio'"
                :seccion="seccion"
            />
            <EnvolturaSeccion
                v-else-if="seccion.tipo === 'capas'"
                :seccion="seccion"
                etiqueta="div"
            >
                <div class="contenedor-tienda py-10 lg:py-14">
                    <CapasImpresion />
                </div>
            </EnvolturaSeccion>
            <SeccionPreguntas
                v-else-if="seccion.tipo === 'preguntas'"
                :seccion="seccion"
            />
            <SeccionLlamado
                v-else-if="seccion.tipo === 'llamado'"
                :seccion="seccion"
            />
            <SeccionTextoLargo
                v-else-if="seccion.tipo === 'texto_largo'"
                :seccion="seccion"
            />
        </template>
    </div>
</template>
