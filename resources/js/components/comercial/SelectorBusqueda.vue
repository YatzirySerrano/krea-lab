<script setup lang="ts" generic="T extends ResultadoBusqueda">
import { useHttp } from '@inertiajs/vue3';
import { Search, X } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { computed, ref, useId } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import type { ResultadoBusqueda } from '@/types/comercial';
import type { RouteDefinition, RouteQueryOptions } from '@/wayfinder';

/**
 * Combobox con búsqueda en el servidor (clientes, variantes). El endpoint responde `{ resultados: T[] }`.
 */
const props = withDefaults(
    defineProps<{
        ruta: (opciones?: RouteQueryOptions) => RouteDefinition<'get'>;
        id?: string;
        invalido?: boolean;
        describedBy?: string;
        placeholder?: string;
        textoVacio?: string;
    }>(),
    {
        id: undefined,
        invalido: false,
        describedBy: undefined,
        placeholder: 'Buscar',
        textoVacio: 'Sin coincidencias.',
    },
);

const seleccionado = defineModel<T | null>({ default: null });

const idLista = `lista-busqueda-${useId()}`;
const texto = ref('');
const resultados = ref<T[]>([]) as { value: T[] };
const abierto = ref(false);
const cargando = ref(false);
const errorBusqueda = ref(false);
const indiceActivo = ref(-1);
const http = useHttp<Record<string, never>, { resultados: T[] }>({});
let secuencia = 0;

const idOpcionActiva = computed(() =>
    indiceActivo.value >= 0 ? `${idLista}-${indiceActivo.value}` : undefined,
);

async function consultar(): Promise<void> {
    const actual = ++secuencia;
    cargando.value = true;
    errorBusqueda.value = false;

    try {
        const respuesta = await http.submit(
            props.ruta({ query: { buscar: texto.value.trim() } }),
        );

        if (actual === secuencia) {
            resultados.value = respuesta.resultados;
            indiceActivo.value = resultados.value.length > 0 ? 0 : -1;
        }
    } catch {
        if (actual === secuencia) {
            errorBusqueda.value = true;
            resultados.value = [];
        }
    } finally {
        if (actual === secuencia) {
            cargando.value = false;
        }
    }
}

const consultarConRetraso = useDebounceFn(consultar, 250);

function alEscribir(valor: string | number): void {
    texto.value = String(valor);
    abierto.value = true;
    void consultarConRetraso();
}

function abrir(): void {
    if (!abierto.value) {
        abierto.value = true;
        void consultar();
    }
}

function elegir(resultado: T): void {
    seleccionado.value = resultado;
    abierto.value = false;
    texto.value = '';
}

function alTeclear(evento: KeyboardEvent): void {
    if (evento.key === 'ArrowDown') {
        evento.preventDefault();
        abrir();
        indiceActivo.value = Math.min(
            indiceActivo.value + 1,
            resultados.value.length - 1,
        );
    } else if (evento.key === 'ArrowUp') {
        evento.preventDefault();
        indiceActivo.value = Math.max(indiceActivo.value - 1, 0);
    } else if (evento.key === 'Enter') {
        const resultado = resultados.value[indiceActivo.value];

        if (abierto.value && resultado) {
            evento.preventDefault();
            elegir(resultado);
        }
    } else if (evento.key === 'Escape') {
        abierto.value = false;
    }
}

function alSalir(): void {
    window.setTimeout(() => {
        abierto.value = false;
    }, 120);
}
</script>

<template>
    <div class="relative">
        <div
            v-if="seleccionado"
            class="flex min-h-8 items-center gap-2 rounded-md border border-input px-2.5 py-1 text-compacto"
            :aria-invalid="invalido || undefined"
        >
            <div class="min-w-0 flex-1">
                <span class="block truncate font-medium">{{
                    seleccionado.nombre
                }}</span>
                <span
                    v-if="seleccionado.detalle"
                    class="block truncate text-xs text-muted-foreground"
                    >{{ seleccionado.detalle }}</span
                >
            </div>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                class="h-7 shrink-0"
                :aria-label="`Cambiar ${seleccionado.nombre}`"
                @click="seleccionado = null"
            >
                <X />
                Cambiar
            </Button>
        </div>

        <template v-else>
            <Search
                class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                :id="id"
                :model-value="texto"
                type="search"
                role="combobox"
                autocomplete="off"
                :placeholder="placeholder"
                :aria-expanded="abierto"
                :aria-controls="idLista"
                aria-autocomplete="list"
                :aria-activedescendant="idOpcionActiva"
                :aria-invalid="invalido || undefined"
                :aria-describedby="describedBy"
                class="h-8 pl-8 md:text-compacto [&::-webkit-search-cancel-button]:hidden"
                @update:model-value="alEscribir"
                @focus="abrir"
                @blur="alSalir"
                @keydown="alTeclear"
            />
            <div
                v-if="abierto"
                class="absolute top-full right-0 left-0 z-50 mt-1 max-h-72 overflow-y-auto rounded-md border bg-popover text-popover-foreground shadow-md"
            >
                <div
                    v-if="cargando && resultados.length === 0"
                    class="flex items-center gap-2 px-3 py-2 text-compacto text-muted-foreground"
                >
                    <Spinner />
                    Buscando…
                </div>
                <p
                    v-else-if="errorBusqueda"
                    class="px-3 py-2 text-compacto text-danger-foreground"
                >
                    No se pudo buscar. Intenta de nuevo.
                </p>
                <p
                    v-else-if="resultados.length === 0"
                    class="px-3 py-2 text-compacto text-muted-foreground"
                >
                    {{ textoVacio }}
                </p>
                <ul :id="idLista" role="listbox" class="divide-y">
                    <li
                        v-for="(resultado, indice) in resultados"
                        :id="`${idLista}-${indice}`"
                        :key="resultado.id"
                        role="option"
                        :aria-selected="indice === indiceActivo"
                        class="cursor-pointer px-3 py-1.5 text-compacto"
                        :class="indice === indiceActivo ? 'bg-accent' : ''"
                        @mousedown.prevent="elegir(resultado)"
                        @mouseenter="indiceActivo = indice"
                    >
                        <span class="block truncate">{{
                            resultado.nombre
                        }}</span>
                        <span
                            v-if="resultado.detalle"
                            class="block truncate font-mono text-xs text-muted-foreground"
                            >{{ resultado.detalle }}</span
                        >
                    </li>
                </ul>
            </div>
        </template>
    </div>
</template>
