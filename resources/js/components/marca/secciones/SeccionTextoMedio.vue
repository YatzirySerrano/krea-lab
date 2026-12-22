<script setup lang="ts">
import { computed } from 'vue';
import BarridoLaser from '@/components/marca/BarridoLaser.vue';
import EnlaceEditorial from '@/components/marca/EnlaceEditorial.vue';
import FotoEditorial from '@/components/marca/FotoEditorial.vue';
import TituloRevelado from '@/components/marca/TituloRevelado.vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import type { SeccionTextoMedio } from '@/types/contenido';

/** Texto + medio en composición asimétrica. Variantes: `medio-derecha` (por omisión) | `medio-izquierda`. */
const props = defineProps<{ seccion: SeccionTextoMedio }>();

const medioIzquierda = computed(
    () => props.seccion.variante === 'medio-izquierda',
);
const tituloId = computed(() => `seccion-${props.seccion.id}-titulo`);
const revelar = computed(() => props.seccion.efectos.revelado);
</script>

<template>
    <EnvolturaSeccion :seccion="seccion" :titulo-id="tituloId">
        <div
            class="contenedor-tienda grid items-center gap-10 py-20 lg:grid-cols-12 lg:gap-6 lg:py-32"
        >
            <div
                class="flex flex-col gap-6 lg:col-span-5"
                :class="
                    medioIzquierda
                        ? 'lg:order-2 lg:col-start-8'
                        : 'lg:col-start-1'
                "
            >
                <TituloRevelado
                    :id="tituloId"
                    :texto="seccion.datos.titulo"
                    :animar="revelar"
                    class="titular text-seccion"
                />
                <p
                    v-reveal:up="revelar ? { retraso: 120 } : false"
                    class="max-w-prose text-comercial whitespace-pre-line text-sup-texto-2"
                >
                    {{ seccion.datos.texto }}
                </p>
                <div
                    v-if="seccion.datos.enlace"
                    v-reveal:fade="revelar ? { retraso: 200 } : false"
                >
                    <EnlaceEditorial :enlace="seccion.datos.enlace" />
                </div>
            </div>

            <div
                v-if="seccion.datos.medio"
                class="lg:col-span-6"
                :class="
                    medioIzquierda
                        ? 'lg:order-1 lg:col-start-1'
                        : 'lg:col-start-7'
                "
            >
                <BarridoLaser :activo="seccion.datos.barridoLaser">
                    <FotoEditorial
                        :medio="seccion.datos.medio"
                        relacion="4/5"
                        sizes="(min-width: 1024px) 50vw, 100vw"
                        :parallax="seccion.efectos.parallax"
                        :revelar="revelar"
                    />
                </BarridoLaser>
            </div>
        </div>
    </EnvolturaSeccion>
</template>
