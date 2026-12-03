<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { Search, X } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { computed, ref, useId } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { buscar } from '@/routes/admin/inventario/articulos';
import type { ArticuloResumen } from '@/types/inventario';
import { formatearCantidad } from './formato';

/**
 * Selector de artículos de inventario (materiales y variantes con inventario) con búsqueda en el servidor.
 * La existencia mostrada es la del almacén indicado o la total.
 */
const props = withDefaults(
    defineProps<{
        id?: string;
        almacenId?: string;
        proveedorId?: string;
        invalido?: boolean;
        describedBy?: string;
        placeholder?: string;
        excluir?: number[];
        deshabilitado?: boolean;
    }>(),
    {
        id: undefined,
        almacenId: '',
        proveedorId: '',
        invalido: false,
        describedBy: undefined,
        placeholder: 'Buscar por nombre o SKU',
        excluir: () => [],
        deshabilitado: false,
    },
);

const seleccionado = defineModel<ArticuloResumen | null>({ default: null });

const emit = defineEmits<{
    seleccionar: [articulo: ArticuloResumen];
}>();

const idLista = `lista-articulos-${useId()}`;
const texto = ref('');
const resultados = ref<ArticuloResumen[]>([]);
const abierto = ref(false);
const cargando = ref(false);
const errorBusqueda = ref(false);
const indiceActivo = ref(-1);
const http = useHttp<Record<string, never>, { articulos: ArticuloResumen[] }>(
    {},
);
let secuencia = 0;

const idOpcionActiva = computed(() =>
    indiceActivo.value >= 0 ? `${idLista}-${indiceActivo.value}` : undefined,
);

async function consultar(): Promise<void> {
    const actual = ++secuencia;
    cargando.value = true;
    errorBusqueda.value = false;

    const query: Record<string, string> = { buscar: texto.value.trim() };

    if (props.almacenId !== '') {
        query.almacen = props.almacenId;
    }

    if (props.proveedorId !== '') {
        query.proveedor = props.proveedorId;
    }

    try {
        const respuesta = await http.submit(buscar({ query }));

        if (actual === secuencia) {
            resultados.value = respuesta.articulos.filter(
                (articulo) => !props.excluir.includes(articulo.id),
            );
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
    if (abierto.value) {
        return;
    }

    abierto.value = true;
    void consultar();
}

function elegir(articulo: ArticuloResumen): void {
    seleccionado.value = articulo;
    emit('seleccionar', articulo);
    abierto.value = false;
    texto.value = '';
}

function limpiar(): void {
    seleccionado.value = null;
    resultados.value = [];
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
        const articulo = resultados.value[indiceActivo.value];

        if (abierto.value && articulo) {
            evento.preventDefault();
            elegir(articulo);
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
            class="flex min-h-8 items-center gap-2 rounded-md border border-input bg-transparent px-2.5 py-1 text-compacto"
            :aria-invalid="invalido || undefined"
        >
            <div class="min-w-0 flex-1">
                <span class="block truncate font-medium">{{
                    seleccionado.nombre
                }}</span>
                <span class="block truncate text-xs text-muted-foreground">
                    <span v-if="seleccionado.sku" class="font-mono">{{
                        seleccionado.sku
                    }}</span>
                    · {{ seleccionado.tipo }} · Existencia
                    <span data-numerico>{{
                        formatearCantidad(seleccionado.existencia)
                    }}</span>
                    {{ seleccionado.unidad }}
                </span>
            </div>
            <Button
                v-if="!deshabilitado"
                type="button"
                variant="ghost"
                size="sm"
                class="h-7 shrink-0"
                :aria-label="`Cambiar artículo ${seleccionado.nombre}`"
                @click="limpiar"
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
                :disabled="deshabilitado"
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
                    Sin artículos activos que coincidan.
                </p>
                <ul
                    :id="idLista"
                    role="listbox"
                    aria-label="Artículos"
                    class="divide-y"
                >
                    <li
                        v-for="(articulo, indice) in resultados"
                        :id="`${idLista}-${indice}`"
                        :key="articulo.id"
                        role="option"
                        :aria-selected="indice === indiceActivo"
                        class="flex cursor-pointer items-center justify-between gap-3 px-3 py-1.5 text-compacto"
                        :class="indice === indiceActivo ? 'bg-accent' : ''"
                        @mousedown.prevent="elegir(articulo)"
                        @mouseenter="indiceActivo = indice"
                    >
                        <span class="min-w-0">
                            <span class="block truncate">{{
                                articulo.nombre
                            }}</span>
                            <span
                                class="block truncate text-xs text-muted-foreground"
                            >
                                <span v-if="articulo.sku" class="font-mono">{{
                                    articulo.sku
                                }}</span>
                                · {{ articulo.tipo }}
                            </span>
                        </span>
                        <span
                            class="shrink-0 text-xs text-muted-foreground"
                            data-numerico
                        >
                            {{ formatearCantidad(articulo.existencia) }}
                            {{ articulo.unidad }}
                        </span>
                    </li>
                </ul>
            </div>
        </template>
    </div>
</template>
