<script setup lang="ts">
import { MapPin, Package, Store, Truck } from '@lucide/vue';
import { computed } from 'vue';
import type { Component } from 'vue';
import EnlaceEditorial from '@/components/marca/EnlaceEditorial.vue';
import { formatearPrecio } from '@/components/marca/formato';
import TituloRevelado from '@/components/marca/TituloRevelado.vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import type { SeccionEnvios } from '@/types/contenido';

/**
 * Envíos (`lista`): los métodos de envío activos configurados en el ERP como lista
 * editorial con separadores de 1 px (nombre, descripción, «desde $X» solo si hay costo,
 * tiempo solo si existe). Sin métodos: solo el texto y el enlace. Nunca cifras fijas.
 */
const props = defineProps<{ seccion: SeccionEnvios }>();

const tituloId = computed(() => `seccion-${props.seccion.id}-titulo`);
const revelar = computed(() => props.seccion.efectos.revelado);
const metodos = computed(() => props.seccion.datos.metodos);

const ICONOS: Record<string, Component> = {
    paqueteria: Truck,
    recoger_en_tienda: Store,
    entrega_local: MapPin,
};

function icono(tipo: string): Component {
    return ICONOS[tipo] ?? Package;
}
</script>

<template>
    <EnvolturaSeccion :seccion="seccion" :titulo-id="tituloId">
        <div
            class="contenedor-tienda grid gap-12 py-20 lg:grid-cols-12 lg:gap-6 lg:py-28"
        >
            <div
                class="flex flex-col gap-6"
                :class="
                    metodos.length
                        ? 'lg:col-span-4'
                        : 'lg:col-span-8 lg:col-start-1'
                "
            >
                <TituloRevelado
                    :id="tituloId"
                    :texto="seccion.datos.titulo"
                    :animar="revelar"
                    class="titular text-seccion"
                />
                <p
                    v-if="seccion.datos.texto"
                    v-reveal:up="revelar ? { retraso: 120 } : false"
                    class="max-w-md text-comercial whitespace-pre-line text-sup-texto-2"
                >
                    {{ seccion.datos.texto }}
                </p>
                <div v-if="seccion.datos.enlace">
                    <EnlaceEditorial :enlace="seccion.datos.enlace" />
                </div>
            </div>

            <ul
                v-if="metodos.length"
                class="border-t border-sup-borde lg:col-span-7 lg:col-start-6"
                data-envios-metodos
            >
                <li
                    v-for="(metodo, indice) in metodos"
                    :key="metodo.id"
                    v-reveal:up="revelar ? indice * 80 : false"
                    class="grid grid-cols-[auto_1fr] gap-x-5 gap-y-3 border-b border-sup-borde py-7 sm:grid-cols-[auto_1fr_auto] sm:gap-x-8 lg:py-9"
                    data-envio-metodo
                >
                    <component
                        :is="icono(metodo.tipo)"
                        class="mt-1 size-6 text-sup-acento"
                        :stroke-width="1.5"
                        aria-hidden="true"
                    />
                    <div class="flex min-w-0 flex-col gap-2">
                        <h3
                            class="font-display text-[clamp(1.375rem,1.1rem+1vw,2rem)] leading-tight font-semibold tracking-[-0.02em]"
                        >
                            {{ metodo.nombre }}
                        </h3>
                        <p
                            v-if="metodo.descripcion"
                            class="max-w-prose text-comercial whitespace-pre-line text-sup-texto-2"
                        >
                            {{ metodo.descripcion }}
                        </p>
                    </div>
                    <dl
                        v-if="
                            metodo.costoDesdeCentavos !== null || metodo.tiempo
                        "
                        class="col-start-2 flex flex-col gap-1 text-sm sm:col-start-3 sm:items-end sm:text-right"
                    >
                        <div
                            v-if="metodo.costoDesdeCentavos !== null"
                            class="flex items-baseline gap-1.5"
                        >
                            <dt class="text-sup-texto-2">Desde</dt>
                            <dd class="font-medium" data-numerico>
                                {{ formatearPrecio(metodo.costoDesdeCentavos) }}
                            </dd>
                        </div>
                        <div v-if="metodo.tiempo">
                            <dt class="sr-only">Tiempo de entrega</dt>
                            <dd class="text-sup-texto-2">
                                {{ metodo.tiempo }}
                            </dd>
                        </div>
                    </dl>
                </li>
            </ul>
        </div>
    </EnvolturaSeccion>
</template>
