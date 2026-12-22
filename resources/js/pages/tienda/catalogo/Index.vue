<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import BarraTienda from '@/components/tienda/BarraTienda.vue';
import ImagenMedio from '@/components/tienda/ImagenMedio.vue';
import MetaSeo from '@/components/tienda/MetaSeo';
import Migas from '@/components/tienda/Migas.vue';
import NodoCategorias from '@/components/tienda/NodoCategorias.vue';
import PaginacionTienda from '@/components/tienda/PaginacionTienda.vue';
import TarjetaProducto from '@/components/tienda/TarjetaProducto.vue';
import type { OrdenCatalogo, PropsCatalogo } from '@/types/tienda';

/**
 * Catálogo, categoría, colección y búsqueda. Los filtros viajan en la URL y el servidor resuelve todo:
 * el cliente no calcula precios ni disponibilidad.
 */
const props = defineProps<PropsCatalogo>();

const ordenes: { valor: OrdenCatalogo; etiqueta: string }[] = [
    { valor: 'relevancia', etiqueta: 'Relevancia' },
    { valor: 'novedades', etiqueta: 'Novedades' },
    { valor: 'precio_asc', etiqueta: 'Precio: menor a mayor' },
    { valor: 'precio_desc', etiqueta: 'Precio: mayor a menor' },
];

const estado = reactive({
    atributos: Object.fromEntries(
        Object.entries(props.filtros.atributos).map(([clave, valores]) => [
            clave,
            [...valores],
        ]),
    ) as Record<string, string[]>,
    disponibilidad: props.filtros.disponibilidad ?? '',
    precio_min: props.filtros.precio_min?.toString() ?? '',
    precio_max: props.filtros.precio_max?.toString() ?? '',
    personalizable: props.filtros.personalizable,
    orden: props.filtros.orden,
});

function consulta(): Record<string, unknown> {
    const parametros: Record<string, unknown> = {};

    if (props.filtros.q) {
        parametros.q = props.filtros.q;
    }

    if (
        props.contexto.tipo === 'catalogo' ||
        props.contexto.tipo === 'busqueda'
    ) {
        if (props.filtros.categoria) {
            parametros.categoria = props.filtros.categoria;
        }

        if (props.filtros.coleccion) {
            parametros.coleccion = props.filtros.coleccion;
        }
    }

    const atributos = Object.fromEntries(
        Object.entries(estado.atributos).filter(
            ([, valores]) => valores.length > 0,
        ),
    );

    if (Object.keys(atributos).length > 0) {
        parametros.atributos = atributos;
    }

    if (estado.disponibilidad) {
        parametros.disponibilidad = estado.disponibilidad;
    }

    if (/^\d+$/.test(estado.precio_min)) {
        parametros.precio_min = estado.precio_min;
    }

    if (/^\d+$/.test(estado.precio_max)) {
        parametros.precio_max = estado.precio_max;
    }

    if (estado.personalizable) {
        parametros.personalizable = 1;
    }

    if (estado.orden !== 'relevancia') {
        parametros.orden = estado.orden;
    }

    return parametros;
}

function aplicar(): void {
    router.get(props.contexto.url, consulta() as never, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
}

function alternarValor(atributo: string, valor: string): void {
    const actuales = estado.atributos[atributo] ?? [];
    estado.atributos[atributo] = actuales.includes(valor)
        ? actuales.filter((v) => v !== valor)
        : [...actuales, valor];
    aplicar();
}

function limpiar(): void {
    estado.atributos = {};
    estado.disponibilidad = '';
    estado.precio_min = '';
    estado.precio_max = '';
    estado.personalizable = false;
    estado.orden = 'relevancia';
    aplicar();
}
</script>

<template>
    <div class="flex flex-1 flex-col">
        <MetaSeo :seo="seo" />
        <BarraTienda :busqueda-inicial="filtros.q" />

        <div
            class="mx-auto flex w-full max-w-6xl flex-col gap-8 px-4 py-10 sm:px-6"
        >
            <header class="flex flex-col gap-4">
                <Migas :migas="migas" />
                <div class="grid items-end gap-6 lg:grid-cols-[2fr_1fr]">
                    <div class="flex flex-col gap-3">
                        <h1
                            class="text-3xl font-semibold tracking-tight sm:text-4xl"
                        >
                            {{ contexto.titulo }}
                        </h1>
                        <p
                            v-if="contexto.descripcion"
                            class="max-w-2xl whitespace-pre-line text-muted-foreground"
                        >
                            {{ contexto.descripcion }}
                        </p>
                    </div>
                    <div
                        v-if="contexto.medio"
                        class="aspect-[3/2] overflow-hidden rounded-md"
                    >
                        <ImagenMedio
                            :medio="contexto.medio"
                            carga="eager"
                            clase="h-full w-full"
                        />
                    </div>
                </div>
            </header>

            <div class="grid gap-10 lg:grid-cols-[15rem_minmax(0,1fr)]">
                <aside class="flex flex-col gap-8 text-sm" aria-label="Filtros">
                    <section
                        v-if="facetas.categorias.length"
                        aria-labelledby="filtro-categorias"
                    >
                        <h2 id="filtro-categorias" class="mb-3 font-medium">
                            Categorías
                        </h2>
                        <NodoCategorias
                            :nodos="facetas.categorias"
                            :activa="filtros.categoria"
                        />
                    </section>

                    <section
                        v-if="facetas.colecciones.length"
                        aria-labelledby="filtro-colecciones"
                    >
                        <h2 id="filtro-colecciones" class="mb-3 font-medium">
                            Colecciones
                        </h2>
                        <ul class="flex flex-col gap-1.5">
                            <li
                                v-for="coleccion in facetas.colecciones"
                                :key="coleccion.id"
                            >
                                <Link
                                    :href="coleccion.url"
                                    class="hover:text-foreground hover:underline"
                                    :class="
                                        filtros.coleccion === coleccion.slug
                                            ? 'font-medium text-foreground'
                                            : 'text-muted-foreground'
                                    "
                                    >{{ coleccion.nombre }}</Link
                                >
                            </li>
                        </ul>
                    </section>

                    <fieldset
                        v-for="atributo in facetas.atributos"
                        :key="atributo.slug"
                        class="flex flex-col gap-2"
                    >
                        <legend class="mb-2 font-medium">
                            {{ atributo.nombre }}
                        </legend>
                        <label
                            v-for="valor in atributo.valores"
                            :key="valor.slug"
                            class="flex cursor-pointer items-center gap-2"
                        >
                            <input
                                type="checkbox"
                                class="size-4 accent-foreground"
                                :checked="
                                    (
                                        estado.atributos[atributo.slug] ?? []
                                    ).includes(valor.slug)
                                "
                                @change="
                                    alternarValor(atributo.slug, valor.slug)
                                "
                            />
                            <span
                                v-if="valor.colorHex"
                                class="size-3.5 rounded-full border"
                                :style="{ backgroundColor: valor.colorHex }"
                                aria-hidden="true"
                            />
                            {{ valor.valor }}
                        </label>
                    </fieldset>

                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-2 font-medium">Disponibilidad</legend>
                        <label
                            v-for="opcion in [
                                { valor: '', etiqueta: 'Todas' },
                                {
                                    valor: 'en_existencia',
                                    etiqueta: 'En existencia',
                                },
                                {
                                    valor: 'bajo_pedido',
                                    etiqueta: 'Bajo pedido',
                                },
                            ]"
                            :key="opcion.valor"
                            class="flex cursor-pointer items-center gap-2"
                        >
                            <input
                                v-model="estado.disponibilidad"
                                type="radio"
                                name="disponibilidad"
                                class="size-4 accent-foreground"
                                :value="opcion.valor"
                                @change="aplicar"
                            />
                            {{ opcion.etiqueta }}
                        </label>
                    </fieldset>

                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-2 font-medium">Precio (MXN)</legend>
                        <form
                            class="flex items-center gap-2"
                            @submit.prevent="aplicar"
                        >
                            <label class="sr-only" for="precio-min"
                                >Mínimo</label
                            >
                            <input
                                id="precio-min"
                                v-model="estado.precio_min"
                                inputmode="numeric"
                                pattern="\d*"
                                placeholder="Mín."
                                class="h-8 w-20 rounded-md border bg-transparent px-2"
                            />
                            <span aria-hidden="true">–</span>
                            <label class="sr-only" for="precio-max"
                                >Máximo</label
                            >
                            <input
                                id="precio-max"
                                v-model="estado.precio_max"
                                inputmode="numeric"
                                pattern="\d*"
                                placeholder="Máx."
                                class="h-8 w-20 rounded-md border bg-transparent px-2"
                            />
                            <button
                                type="submit"
                                class="h-8 rounded-md border px-2 hover:bg-accent"
                            >
                                Aplicar
                            </button>
                        </form>
                    </fieldset>

                    <label class="flex cursor-pointer items-center gap-2">
                        <input
                            v-model="estado.personalizable"
                            type="checkbox"
                            class="size-4 accent-foreground"
                            @change="aplicar"
                        />
                        Solo personalizables
                    </label>

                    <button
                        type="button"
                        class="w-fit text-muted-foreground underline underline-offset-4 hover:text-foreground"
                        @click="limpiar"
                    >
                        Quitar filtros
                    </button>
                </aside>

                <div class="flex flex-col gap-6">
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 text-sm"
                    >
                        <p
                            class="text-muted-foreground tabular-nums"
                            role="status"
                        >
                            {{ productos.total }}
                            {{
                                productos.total === 1 ? 'producto' : 'productos'
                            }}
                        </p>
                        <label class="flex items-center gap-2">
                            <span class="text-muted-foreground"
                                >Ordenar por</span
                            >
                            <select
                                v-model="estado.orden"
                                class="h-8 rounded-md border bg-background px-2"
                                @change="aplicar"
                            >
                                <option
                                    v-for="orden in ordenes"
                                    :key="orden.valor"
                                    :value="orden.valor"
                                >
                                    {{ orden.etiqueta }}
                                </option>
                            </select>
                        </label>
                    </div>

                    <div
                        v-if="productos.data.length"
                        class="grid grid-cols-2 gap-x-4 gap-y-10 sm:grid-cols-3"
                    >
                        <TarjetaProducto
                            v-for="producto in productos.data"
                            :key="producto.id"
                            :producto="producto"
                        />
                    </div>
                    <div
                        v-else
                        class="flex flex-col items-start gap-3 border-y py-16"
                    >
                        <p class="font-medium">Sin resultados</p>
                        <p class="text-sm text-muted-foreground">
                            Prueba con otros filtros o términos de búsqueda.
                        </p>
                    </div>

                    <PaginacionTienda :paginador="productos" />
                </div>
            </div>
        </div>
    </div>
</template>
