<script setup lang="ts">
import { Plus } from '@lucide/vue';
import { computed } from 'vue';
import TituloRevelado from '@/components/marca/TituloRevelado.vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import type { PreguntaFrecuente, SeccionPreguntas } from '@/types/contenido';

/**
 * Preguntas frecuentes con <details> nativo (accesible y funcional sin JS),
 * agrupadas por categoría cuando el CMS la define.
 */
const props = defineProps<{ seccion: SeccionPreguntas }>();

const tituloId = computed(() => `seccion-${props.seccion.id}-titulo`);

const grupos = computed(() => {
    const mapa = new Map<string, PreguntaFrecuente[]>();

    for (const pregunta of props.seccion.datos.preguntas) {
        const clave = pregunta.categoria ?? '';
        mapa.set(clave, [...(mapa.get(clave) ?? []), pregunta]);
    }

    return Array.from(mapa, ([categoria, preguntas]) => ({
        categoria,
        preguntas,
    }));
});
</script>

<template>
    <EnvolturaSeccion :seccion="seccion" :titulo-id="tituloId">
        <div
            class="contenedor-tienda grid gap-10 py-20 lg:grid-cols-12 lg:gap-6 lg:py-28"
        >
            <div class="lg:col-span-4">
                <TituloRevelado
                    :id="tituloId"
                    :texto="seccion.datos.titulo"
                    :animar="seccion.efectos.revelado"
                    class="titular text-seccion lg:sticky lg:top-[calc(var(--altura-encabezado)+2rem)]"
                />
            </div>

            <div class="flex flex-col gap-12 lg:col-span-7 lg:col-start-6">
                <div v-for="grupo in grupos" :key="grupo.categoria">
                    <h3
                        v-if="grupo.categoria"
                        class="mb-3 text-tecnico font-medium text-sup-texto-2"
                    >
                        {{ grupo.categoria }}
                    </h3>
                    <div class="border-t border-sup-borde">
                        <details
                            v-for="pregunta in grupo.preguntas"
                            :key="pregunta.id"
                            class="group/pregunta border-b border-sup-borde"
                        >
                            <summary
                                class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-6 py-4 font-display text-lg font-medium outline-none focus-visible:text-sup-acento focus-visible:underline sm:text-xl [&::-webkit-details-marker]:hidden"
                            >
                                <span>{{ pregunta.pregunta }}</span>
                                <Plus
                                    class="size-5 shrink-0 text-sup-acento transition-transform duration-(--duracion-lenta) ease-marca group-open/pregunta:rotate-45"
                                    aria-hidden="true"
                                />
                            </summary>
                            <p
                                class="max-w-prose pb-6 text-comercial whitespace-pre-line text-sup-texto-2"
                            >
                                {{ pregunta.respuesta }}
                            </p>
                        </details>
                    </div>
                </div>
            </div>
        </div>
    </EnvolturaSeccion>
</template>
