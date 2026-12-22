<script setup lang="ts">
import { computed } from 'vue';
import BotonMagnetico from '@/components/marca/BotonMagnetico.vue';
import TituloRevelado from '@/components/marca/TituloRevelado.vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import type { SeccionLlamado } from '@/types/contenido';

/** Llamado a la acción de cierre: titular amplio y hasta dos acciones. */
const props = defineProps<{ seccion: SeccionLlamado }>();

const tituloId = computed(() => `seccion-${props.seccion.id}-titulo`);
const revelar = computed(() => props.seccion.efectos.revelado);
</script>

<template>
    <EnvolturaSeccion :seccion="seccion" :titulo-id="tituloId">
        <div
            class="contenedor-tienda grid gap-10 py-24 lg:grid-cols-12 lg:items-end lg:gap-6 lg:py-36"
        >
            <div class="flex flex-col gap-6 lg:col-span-8">
                <TituloRevelado
                    :id="tituloId"
                    :texto="seccion.datos.titulo"
                    :animar="revelar"
                    class="titular text-seccion"
                />
                <p
                    v-if="seccion.datos.texto"
                    v-reveal:up="revelar ? { retraso: 120 } : false"
                    class="max-w-xl text-comercial whitespace-pre-line text-sup-texto-2"
                >
                    {{ seccion.datos.texto }}
                </p>
            </div>
            <div
                v-if="seccion.datos.ctaPrimario || seccion.datos.ctaSecundario"
                v-reveal:up="revelar ? { retraso: 200 } : false"
                class="flex flex-wrap gap-3 lg:col-span-4 lg:justify-end"
            >
                <BotonMagnetico
                    v-if="seccion.datos.ctaPrimario"
                    :href="seccion.datos.ctaPrimario.url"
                >
                    {{ seccion.datos.ctaPrimario.texto }}
                </BotonMagnetico>
                <BotonMagnetico
                    v-if="seccion.datos.ctaSecundario"
                    :href="seccion.datos.ctaSecundario.url"
                    variante="secundario"
                >
                    {{ seccion.datos.ctaSecundario.texto }}
                </BotonMagnetico>
            </div>
        </div>
    </EnvolturaSeccion>
</template>
