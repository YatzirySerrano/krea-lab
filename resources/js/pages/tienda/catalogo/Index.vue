<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { SlidersHorizontal } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import EstadoVacioTienda from '@/components/tienda/EstadoVacioTienda.vue';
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

const opcionesDisponibilidad = [
    { valor: '', etiqueta: 'Todas' },
    { valor: 'en_existencia', etiqueta: 'En existencia' },
    { valor: 'bajo_pedido', etiqueta: 'Bajo pedido' },
];

/** Término del buscador de la página (solo en el contexto de búsqueda). */
const termino = ref(props.filtros.q ?? '');

function buscarDeNuevo(): void {
    const q = termino.value.trim();

    if (q === '') {
        return;
    }

    router.get(props.contexto.url, { ...consulta(), q } as never);
}

const hayFiltrosActivos = computed(
    () =>
        Object.values(estado.atributos).some((v) => v.length > 0) ||
        estado.disponibilidad !== '' ||
        estado.precio_min !== '' ||
        estado.precio_max !== '' ||
        estado.personalizable,
);

/** En móvil los filtros se pliegan; abiertos de inicio si ya hay alguno aplicado. */
const filtrosAbiertos = ref(hayFiltrosActivos.value);

const tituloVacio = computed(() =>
    props.contexto.tipo === 'busqueda' && props.filtros.q
        ? `Sin resultados para «${props.filtros.q}»`
        : 'Sin productos que mostrar',
);

const descripcionVacia = computed(() => {
    if (hayFiltrosActivos.value) {
        return 'Ningún producto coincide con los filtros elegidos.';
    }

    return props.contexto.tipo === 'busqueda'
        ? 'Prueba con otro término o explora el catálogo completo.'
        : 'Todavía no hay productos publicados en esta sección.';
});

const claseEnlaceFaceta =
    'inline-flex min-h-11 items-center rounded-sm outline-none hover:text-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring lg:min-h-8';
const claseControl =
    'flex min-h-11 cursor-pointer items-center gap-3 lg:min-h-8';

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

        <div
            class="contenedor-tienda flex w-full flex-col gap-10 pt-8 pb-20 lg:pt-12"
        >
            <header class="flex flex-col gap-5">
                <Migas :migas="migas" />
                <div
                    class="grid items-end gap-8 lg:grid-cols-12"
                    :class="
                        contexto.medio ? '' : 'border-b border-sup-borde pb-8'
                    "
                >
                    <div class="flex flex-col gap-4 lg:col-span-7">
                        <h1 class="titular text-seccion">
                            {{ contexto.titulo }}
                        </h1>
                        <p
                            v-if="contexto.descripcion"
                            class="max-w-2xl text-comercial whitespace-pre-line text-muted-foreground"
                        >
                            {{ contexto.descripcion }}
                        </p>
                        <form
                            v-if="contexto.tipo === 'busqueda'"
                            role="search"
                            method="get"
                            :action="contexto.url"
                            class="flex max-w-xl items-center gap-2"
                            @submit.prevent="buscarDeNuevo"
                        >
                            <label for="busqueda-catalogo" class="sr-only"
                                >Buscar productos</label
                            >
                            <input
                                id="busqueda-catalogo"
                                v-model="termino"
                                name="q"
                                type="search"
                                maxlength="100"
                                enterkeyhint="search"
                                placeholder="Buscar productos"
                                class="h-11 min-w-0 flex-1 rounded-md border border-input bg-surface px-3 text-base outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30"
                            />
                            <button
                                type="submit"
                                class="inline-flex h-11 shrink-0 items-center rounded-md bg-primary px-5 text-sm font-medium text-primary-foreground outline-none hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                            >
                                Buscar
                            </button>
                        </form>
                    </div>
                    <div
                        v-if="contexto.medio"
                        class="aspect-[3/2] overflow-hidden rounded-md bg-muted lg:col-span-5"
                    >
                        <ImagenMedio
                            :medio="contexto.medio"
                            prioridad
                            sizes="(min-width: 1024px) 40vw, 100vw"
                            clase="h-full w-full"
                        />
                    </div>
                </div>
            </header>

            <div class="grid gap-10 lg:grid-cols-12">
                <div class="lg:col-span-3">
                    <button
                        type="button"
                        class="flex min-h-11 w-full items-center justify-between gap-2 border-y border-sup-borde text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring lg:hidden"
                        :aria-expanded="filtrosAbiertos"
                        aria-controls="filtros-catalogo"
                        @click="filtrosAbiertos = !filtrosAbiertos"
                    >
                        <span class="inline-flex items-center gap-2">
                            <SlidersHorizontal
                                class="size-4"
                                aria-hidden="true"
                            />
                            Filtros
                        </span>
                        <span class="text-xs text-muted-foreground">{{
                            filtrosAbiertos ? 'Ocultar' : 'Mostrar'
                        }}</span>
                    </button>
                    <aside
                        id="filtros-catalogo"
                        class="flex-col gap-8 pt-6 text-sm lg:flex lg:pt-0"
                        :class="filtrosAbiertos ? 'flex' : 'hidden'"
                        aria-label="Filtros"
                    >
                        <section
                            v-if="facetas.categorias.length"
                            aria-labelledby="filtro-categorias"
                        >
                            <h2
                                id="filtro-categorias"
                                class="mb-2 font-mono text-tecnico tracking-wide text-muted-foreground uppercase"
                            >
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
                            <h2
                                id="filtro-colecciones"
                                class="mb-2 font-mono text-tecnico tracking-wide text-muted-foreground uppercase"
                            >
                                Colecciones
                            </h2>
                            <ul class="flex flex-col">
                                <li
                                    v-for="coleccion in facetas.colecciones"
                                    :key="coleccion.id"
                                >
                                    <Link
                                        :href="coleccion.url"
                                        prefetch
                                        :class="[
                                            claseEnlaceFaceta,
                                            filtros.coleccion === coleccion.slug
                                                ? 'font-medium text-foreground'
                                                : 'text-muted-foreground',
                                        ]"
                                        :aria-current="
                                            filtros.coleccion === coleccion.slug
                                                ? 'page'
                                                : undefined
                                        "
                                        >{{ coleccion.nombre }}</Link
                                    >
                                </li>
                            </ul>
                        </section>

                        <fieldset
                            v-for="atributo in facetas.atributos"
                            :key="atributo.slug"
                            class="flex flex-col"
                        >
                            <legend
                                class="mb-2 font-mono text-tecnico tracking-wide text-muted-foreground uppercase"
                            >
                                {{ atributo.nombre }}
                            </legend>
                            <label
                                v-for="valor in atributo.valores"
                                :key="valor.slug"
                                :class="claseControl"
                            >
                                <input
                                    type="checkbox"
                                    class="size-4 accent-(--brand)"
                                    :checked="
                                        (
                                            estado.atributos[atributo.slug] ??
                                            []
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

                        <fieldset class="flex flex-col">
                            <legend
                                class="mb-2 font-mono text-tecnico tracking-wide text-muted-foreground uppercase"
                            >
                                Disponibilidad
                            </legend>
                            <label
                                v-for="opcion in opcionesDisponibilidad"
                                :key="opcion.valor"
                                :class="claseControl"
                            >
                                <input
                                    v-model="estado.disponibilidad"
                                    type="radio"
                                    name="disponibilidad"
                                    class="size-4 accent-(--brand)"
                                    :value="opcion.valor"
                                    @change="aplicar"
                                />
                                {{ opcion.etiqueta }}
                            </label>
                        </fieldset>

                        <fieldset class="flex flex-col gap-2">
                            <legend
                                class="mb-2 font-mono text-tecnico tracking-wide text-muted-foreground uppercase"
                            >
                                Precio (MXN)
                            </legend>
                            <form
                                class="flex items-center gap-2"
                                @submit.prevent="aplicar"
                            >
                                <label class="sr-only" for="precio-min"
                                    >Precio mínimo en pesos</label
                                >
                                <input
                                    id="precio-min"
                                    v-model="estado.precio_min"
                                    inputmode="numeric"
                                    pattern="\d*"
                                    placeholder="Mín."
                                    class="h-11 w-20 min-w-0 rounded-md border border-input bg-surface px-2 outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30 lg:h-9"
                                />
                                <span aria-hidden="true">–</span>
                                <label class="sr-only" for="precio-max"
                                    >Precio máximo en pesos</label
                                >
                                <input
                                    id="precio-max"
                                    v-model="estado.precio_max"
                                    inputmode="numeric"
                                    pattern="\d*"
                                    placeholder="Máx."
                                    class="h-11 w-20 min-w-0 rounded-md border border-input bg-surface px-2 outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30 lg:h-9"
                                />
                                <button
                                    type="submit"
                                    class="h-11 rounded-md border border-input px-3 outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring lg:h-9"
                                >
                                    Aplicar
                                </button>
                            </form>
                        </fieldset>

                        <label :class="claseControl">
                            <input
                                v-model="estado.personalizable"
                                type="checkbox"
                                class="size-4 accent-(--brand)"
                                @change="aplicar"
                            />
                            Solo personalizables
                        </label>

                        <button
                            v-if="hayFiltrosActivos"
                            type="button"
                            class="inline-flex min-h-11 w-fit items-center text-muted-foreground underline underline-offset-4 outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring lg:min-h-8"
                            @click="limpiar"
                        >
                            Quitar filtros
                        </button>
                    </aside>
                </div>

                <div class="flex min-w-0 flex-col gap-6 lg:col-span-9">
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 border-b border-sup-borde pb-4 text-sm"
                    >
                        <p
                            class="font-mono text-tecnico text-muted-foreground"
                            role="status"
                            data-numerico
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
                                class="h-11 rounded-md border border-input bg-surface px-2 outline-none focus-visible:ring-2 focus-visible:ring-ring lg:h-9"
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

                    <ul
                        v-if="productos.data.length"
                        class="grid grid-cols-2 gap-x-4 gap-y-10 sm:grid-cols-3 lg:gap-x-6"
                        aria-label="Productos"
                    >
                        <li
                            v-for="(producto, indice) in productos.data"
                            :key="producto.id"
                        >
                            <TarjetaProducto
                                :producto="producto"
                                :prioridad="indice < 2 && !contexto.medio"
                            />
                        </li>
                    </ul>
                    <EstadoVacioTienda
                        v-else
                        :titulo="tituloVacio"
                        :descripcion="descripcionVacia"
                    >
                        <button
                            v-if="hayFiltrosActivos"
                            type="button"
                            class="inline-flex h-11 items-center rounded-md border border-input px-4 text-sm outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                            @click="limpiar"
                        >
                            Quitar filtros
                        </button>
                    </EstadoVacioTienda>

                    <PaginacionTienda :paginador="productos" />
                </div>
            </div>
        </div>
    </div>
</template>
