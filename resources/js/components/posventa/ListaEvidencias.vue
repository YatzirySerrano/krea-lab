<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Paperclip, Upload } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import type { RouteDefinition } from '@/wayfinder';
import type { EvidenciaPosventa } from '@/types/posventa';
import { formatearTamano } from './estados';

/**
 * Evidencia fotográfica en disco privado: cada enlace es una descarga autorizada por el servidor. Si se da
 * `rutaSubir`, permite adjuntar más fotos (JPG, PNG o WebP).
 */
const props = withDefaults(
    defineProps<{
        evidencias: EvidenciaPosventa[];
        rutaSubir?: RouteDefinition<'post'> | null;
        compacto?: boolean;
    }>(),
    { rutaSubir: null, compacto: true },
);

const entrada = ref<HTMLInputElement | null>(null);
const formulario = useForm<{ fotos: File[] }>({ fotos: [] });

function subir(evento: Event): void {
    const archivos = Array.from(
        (evento.target as HTMLInputElement).files ?? [],
    );

    if (archivos.length === 0 || props.rutaSubir === null) {
        return;
    }

    formulario.fotos = archivos;
    formulario.submit(props.rutaSubir, {
        preserveScroll: true,
        forceFormData: true,
        onFinish: () => {
            formulario.reset();

            if (entrada.value) {
                entrada.value.value = '';
            }
        },
    });
}
</script>

<template>
    <section
        class="rounded-md border bg-surface"
        aria-labelledby="seccion-evidencias"
    >
        <div class="flex items-center justify-between gap-3 border-b px-4 py-2">
            <h2
                id="seccion-evidencias"
                class="font-medium"
                :class="compacto ? 'text-compacto' : 'text-sm'"
            >
                Evidencia fotográfica
            </h2>
            <template v-if="rutaSubir">
                <input
                    ref="entrada"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    multiple
                    class="sr-only"
                    aria-label="Adjuntar fotos"
                    @change="subir"
                />
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    :disabled="formulario.processing"
                    @click="entrada?.click()"
                >
                    <Upload />
                    Adjuntar
                </Button>
            </template>
        </div>
        <p
            v-if="Object.keys(formulario.errors).length > 0"
            class="px-4 pt-2 text-xs text-danger-foreground"
        >
            {{ Object.values(formulario.errors)[0] }}
        </p>
        <ul class="divide-y" :class="compacto ? 'text-compacto' : 'text-sm'">
            <li
                v-for="evidencia in evidencias"
                :key="evidencia.id"
                class="flex items-center justify-between gap-3 px-4 py-2"
            >
                <a
                    :href="evidencia.url"
                    class="flex min-w-0 items-center gap-2 hover:underline"
                    target="_blank"
                    rel="noopener"
                >
                    <Paperclip
                        class="size-3.5 shrink-0 text-muted-foreground"
                    />
                    <span class="truncate">{{ evidencia.nombre }}</span>
                </a>
                <span class="shrink-0 text-xs text-muted-foreground"
                    >{{ formatearTamano(evidencia.tamano_bytes) }} ·
                    {{ evidencia.fecha }}</span
                >
            </li>
            <li
                v-if="evidencias.length === 0"
                class="px-4 py-3 text-muted-foreground"
            >
                Sin fotos adjuntas.
            </li>
        </ul>
    </section>
</template>
