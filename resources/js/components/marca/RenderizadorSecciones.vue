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
import SeccionEnvios from '@/components/marca/secciones/SeccionEnvios.vue';
import SeccionGaleria from '@/components/marca/secciones/SeccionGaleria.vue';
import SeccionPersonalizacion from '@/components/marca/secciones/SeccionPersonalizacion.vue';
import { computed } from 'vue';
import type { SeccionContenido } from '@/types/contenido';

/**
 * Renderiza las secciones de una página del CMS en orden, cada tipo con su
 * componente. Un tipo desconocido se omite (nunca rompe la página).
 *
 * - Una sección cuya lista esencial está vacía (productos, colecciones, líneas, escenas,
 *   imágenes, preguntas) no se muestra: nunca huecos ni mensajes de relleno.
 * - `capas` entre dos capítulos de superficie distinta es un puente: sobre el fondo del
 *   capítulo anterior se depositan bandas del color del siguiente. Si no hay vecinos
 *   distintos, se muestran las bandas de marca como separador.
 *
 * @example <RenderizadorSecciones :secciones="pagina.secciones" />
 */
const props = defineProps<{ secciones: SeccionContenido[] }>();

type Superficie = SeccionContenido['superficie'];

function tieneContenido(seccion: SeccionContenido): boolean {
    switch (seccion.tipo) {
        case 'productos':
            return seccion.datos.productos.length > 0;
        case 'colecciones':
            return seccion.datos.colecciones.length > 0;
        case 'indice_lineas':
            return seccion.datos.lineas.length > 0;
        case 'proceso':
            return seccion.datos.escenas.length > 0;
        case 'galeria':
            return seccion.datos.imagenes.length > 0;
        case 'preguntas':
            return seccion.datos.preguntas.length > 0;
        default:
            return true;
    }
}

const visibles = computed(() => {
    const conContenido = props.secciones.filter(tieneContenido);

    return conContenido.map((seccion, indice) => {
        if (seccion.tipo !== 'capas') {
            return { seccion, puente: null };
        }

        const anterior = conContenido
            .slice(0, indice)
            .reverse()
            .find((otra) => otra.tipo !== 'capas');
        const siguiente = conContenido
            .slice(indice + 1)
            .find((otra) => otra.tipo !== 'capas');
        const puente: { desde: Superficie; hacia: Superficie } | null =
            anterior &&
            siguiente &&
            anterior.superficie !== siguiente.superficie
                ? { desde: anterior.superficie, hacia: siguiente.superficie }
                : null;

        return { seccion, puente };
    });
});
</script>

<template>
    <div class="flex flex-col" data-renderizador-secciones>
        <template v-for="{ seccion, puente } in visibles" :key="seccion.id">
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
                v-else-if="seccion.tipo === 'capas' && puente"
                :seccion="{ ...seccion, superficie: puente.desde }"
                etiqueta="div"
            >
                <div
                    :class="`superficie-${puente.hacia}`"
                    class="bg-transparent! pt-16 lg:pt-24"
                >
                    <CapasImpresion puente :capas="6" :grosor="4" />
                </div>
            </EnvolturaSeccion>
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
            <SeccionGaleria
                v-else-if="seccion.tipo === 'galeria'"
                :seccion="seccion"
            />
            <SeccionPersonalizacion
                v-else-if="seccion.tipo === 'personalizacion'"
                :seccion="seccion"
            />
            <SeccionEnvios
                v-else-if="seccion.tipo === 'envios'"
                :seccion="seccion"
            />
        </template>
    </div>
</template>
