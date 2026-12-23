<script setup lang="ts">
import { ArrowDown, ArrowUp, Plus, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { MedioOpcion } from '@/types/contenidoAdmin';
import type { ElementoLista } from './camposSeccion';
import SelectorMedio from './SelectorMedio.vue';

/**
 * Editor de una lista ordenada de elementos de sección:
 * - `imagenes` (galería): `{ medio_id, pie }`, con selector de la biblioteca (solo imágenes).
 * - `pasos` (personalización): `{ titulo, texto }`.
 * Cada elemento se edita como `{ a, b }` (a = medio o título; b = pie o texto) y `FormularioSeccion` lo convierte.
 * Los errores del servidor llegan con la ruta `datos.<clave>.<índice>.<campo>`.
 */

const props = defineProps<{
    clase: 'imagenes' | 'pasos';
    clave: string;
    maximoElementos: number;
    maximoTexto: number;
    medios: MedioOpcion[] | undefined;
    errores: Record<string, string | undefined>;
    describedBy?: string;
}>();

const elementos = defineModel<ElementoLista[]>({ required: true });

function agregar(): void {
    if (elementos.value.length < props.maximoElementos) {
        elementos.value = [...elementos.value, { a: '', b: '' }];
    }
}

function quitar(indice: number): void {
    elementos.value = elementos.value.filter(
        (_, posicion) => posicion !== indice,
    );
}

function mover(indice: number, desplazamiento: -1 | 1): void {
    const destino = indice + desplazamiento;

    if (destino < 0 || destino >= elementos.value.length) {
        return;
    }

    const copia = [...elementos.value];
    [copia[indice], copia[destino]] = [copia[destino]!, copia[indice]!];
    elementos.value = copia;
}

function error(indice: number, campo: string): string | undefined {
    return props.errores[`datos.${props.clave}.${indice}.${campo}`];
}
</script>

<template>
    <div class="flex flex-col gap-2" :aria-describedby="describedBy">
        <ol v-if="elementos.length" class="flex flex-col gap-2">
            <li
                v-for="(elemento, indice) in elementos"
                :key="indice"
                class="grid gap-2 rounded-md border p-2 sm:grid-cols-[1fr_auto]"
            >
                <div class="grid min-w-0 gap-2">
                    <template v-if="clase === 'imagenes'">
                        <SelectorMedio
                            v-model="elemento.a"
                            :medios="medios"
                            solo-imagenes
                            :invalido="Boolean(error(indice, 'medio_id'))"
                        />
                        <Input
                            v-model="elemento.b"
                            :maxlength="maximoTexto"
                            placeholder="Pie de foto (opcional)"
                            :aria-label="`Pie de la imagen ${indice + 1}`"
                            class="h-8 md:text-compacto"
                        />
                        <p
                            v-if="
                                error(indice, 'medio_id') ??
                                error(indice, 'pie')
                            "
                            class="text-xs text-danger-foreground"
                        >
                            {{
                                error(indice, 'medio_id') ??
                                error(indice, 'pie')
                            }}
                        </p>
                    </template>
                    <template v-else>
                        <Input
                            v-model="elemento.a"
                            maxlength="80"
                            :placeholder="`Paso ${indice + 1}: título`"
                            :aria-label="`Título del paso ${indice + 1}`"
                            :aria-invalid="
                                Boolean(error(indice, 'titulo')) || undefined
                            "
                            class="h-8 md:text-compacto"
                        />
                        <Textarea
                            v-model="elemento.b"
                            :rows="2"
                            :maxlength="maximoTexto"
                            :aria-label="`Texto del paso ${indice + 1}`"
                            :aria-invalid="
                                Boolean(error(indice, 'texto')) || undefined
                            "
                            class="md:text-compacto"
                        />
                        <p
                            v-if="
                                error(indice, 'titulo') ??
                                error(indice, 'texto')
                            "
                            class="text-xs text-danger-foreground"
                        >
                            {{
                                error(indice, 'titulo') ??
                                error(indice, 'texto')
                            }}
                        </p>
                    </template>
                </div>
                <div class="flex items-start gap-1 sm:flex-col">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-7"
                        :disabled="indice === 0"
                        aria-label="Subir"
                        @click="mover(indice, -1)"
                    >
                        <ArrowUp />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-7"
                        :disabled="indice === elementos.length - 1"
                        aria-label="Bajar"
                        @click="mover(indice, 1)"
                    >
                        <ArrowDown />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-7"
                        aria-label="Quitar"
                        @click="quitar(indice)"
                    >
                        <Trash2 />
                    </Button>
                </div>
            </li>
        </ol>
        <div>
            <Button
                type="button"
                variant="outline"
                size="sm"
                :disabled="elementos.length >= maximoElementos"
                @click="agregar"
            >
                <Plus />
                {{ clase === 'imagenes' ? 'Agregar imagen' : 'Agregar paso' }}
            </Button>
        </div>
    </div>
</template>
