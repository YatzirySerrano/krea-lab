<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, Search, ShoppingBag, X } from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import BrandMark from '@/components/BrandMark.vue';
import BarraAnuncios from '@/components/publico/BarraAnuncios.vue';
import MenuMovilPublico from '@/components/publico/MenuMovilPublico.vue';
import {
    bloquearDesplazamiento,
    liberarDesplazamiento,
} from '@/composables/useSiteMotion';
import {
    accesosPublicos,
    estaActivoPublico,
    navegacionPublica,
} from '@/lib/navegacionPublica';
import type { ElementoNavegacionPublica } from '@/lib/navegacionPublica';
import { home, login, register } from '@/routes';
// Acción del controlador (archivo propio): el índice `@/routes/admin` arrastraría todas las rutas del ERP.
import panel from '@/actions/App/Http/Controllers/Admin/PanelController';
import { inicio as inicioCuenta } from '@/routes/cuenta';
import type { DatosTienda } from '@/types/tienda';

/**
 * Encabezado de la tienda y del portal: siempre sobre fondo marino (el logotipo
 * es crema). `transparente` lo deja sin fondo sobre un hero oscuro hasta ~24 px de
 * desplazamiento. `ocultable` lo esconde al bajar y lo muestra al subir (nunca con
 * foco dentro, menú abierto o en compra).
 *
 * `anuncios` (solo la tienda) agrega la franja de anuncios encima de la barra; el layout reserva su
 * altura en `--altura-encabezado`. La búsqueda abre un panel (solo existe en el DOM mientras está abierto).
 */
const props = withDefaults(
    defineProps<{
        transparente?: boolean;
        ocultable?: boolean;
        /** Páginas de compra: encabezado siempre visible. */
        compra?: boolean;
        elementos?: ElementoNavegacionPublica[];
        busquedaUrl?: string | null;
        carritoUrl?: string | null;
        carritoCantidad?: number | null;
        anuncios?: DatosTienda['anuncios'];
    }>(),
    {
        transparente: false,
        ocultable: true,
        compra: false,
        elementos: () => navegacionPublica,
        busquedaUrl: accesosPublicos.busqueda,
        carritoUrl: accesosPublicos.carrito,
        carritoCantidad: null,
        anuncios: () => [],
    },
);

const page = usePage();
// Las páginas de error pueden llegar sin props compartidas (p. ej. 404 fuera de una ruta).
const usuario = computed(() => page.props.auth?.user ?? null);
const accesoErp = computed(() => page.props.auth?.accesoErp === true);
const urlActual = computed(() => page.url);

const encabezado = ref<HTMLElement | null>(null);
const desplazado = ref(false);
const oculto = ref(false);
const focoDentro = ref(false);
const menuAbierto = ref(false);
const desplegableAbierto = ref<number | null>(null);
const botonesDesplegable = ref<HTMLButtonElement[]>([]);
const busquedaAbierta = ref(false);
const botonBusqueda = ref<HTMLButtonElement | null>(null);
const campoBusqueda = ref<HTMLInputElement | null>(null);
const textoBusqueda = ref('');

function terminoEnUrl(url: string): string {
    return new URL(url, 'http://local').searchParams.get('q') ?? '';
}

async function abrirBusqueda(): Promise<void> {
    textoBusqueda.value = terminoEnUrl(urlActual.value);
    busquedaAbierta.value = true;
    await nextTick();
    campoBusqueda.value?.focus();
}

function cerrarBusqueda(devolverFoco = false): void {
    busquedaAbierta.value = false;

    if (devolverFoco) {
        botonBusqueda.value?.focus();
    }
}

function enviarBusqueda(): void {
    const q = textoBusqueda.value.trim();

    if (!props.busquedaUrl || q === '') {
        campoBusqueda.value?.focus();

        return;
    }

    router.get(props.busquedaUrl, { q });
}

const solido = computed(
    () =>
        !props.transparente ||
        desplazado.value ||
        menuAbierto.value ||
        busquedaAbierta.value,
);

const visibleForzado = computed(
    () =>
        !props.ocultable ||
        props.compra ||
        focoDentro.value ||
        menuAbierto.value ||
        busquedaAbierta.value ||
        desplegableAbierto.value !== null,
);

watch(visibleForzado, (forzado) => {
    if (forzado) {
        oculto.value = false;
    }
});

let ultimaY = 0;
let cuadro = 0;
let temporizadorHover: ReturnType<typeof setTimeout> | null = null;

function alDesplazar(): void {
    cancelAnimationFrame(cuadro);
    cuadro = requestAnimationFrame(() => {
        const y = Math.max(0, window.scrollY);

        desplazado.value = y > 24;

        if (visibleForzado.value) {
            oculto.value = false;
        } else if (y > 160 && y > ultimaY + 4) {
            oculto.value = true;
        } else if (y < ultimaY - 4 || y <= 160) {
            oculto.value = false;
        }

        ultimaY = y;
    });
}

function cerrarDesplegable(devolverFoco = false): void {
    const indice = desplegableAbierto.value;

    desplegableAbierto.value = null;

    if (devolverFoco && indice !== null) {
        botonesDesplegable.value[indice]?.focus();
    }
}

function alternarDesplegable(indice: number): void {
    desplegableAbierto.value =
        desplegableAbierto.value === indice ? null : indice;
}

function abrirPorHover(indice: number): void {
    if (!window.matchMedia('(hover: hover)').matches) {
        return;
    }

    if (temporizadorHover !== null) {
        clearTimeout(temporizadorHover);
    }

    desplegableAbierto.value = indice;
}

function cerrarPorHover(): void {
    if (!window.matchMedia('(hover: hover)').matches) {
        return;
    }

    temporizadorHover = setTimeout(() => cerrarDesplegable(), 160);
}

function enfocarPrimerHijo(indice: number): void {
    desplegableAbierto.value = indice;
    requestAnimationFrame(() => {
        encabezado.value
            ?.querySelector<HTMLElement>(`#desplegable-${indice} a`)
            ?.focus();
    });
}

function alTeclear(evento: KeyboardEvent): void {
    if (evento.key !== 'Escape') {
        return;
    }

    if (desplegableAbierto.value !== null) {
        cerrarDesplegable(true);
    } else if (busquedaAbierta.value) {
        cerrarBusqueda(true);
    }
}

function alClicFuera(evento: MouseEvent): void {
    if (
        desplegableAbierto.value !== null &&
        encabezado.value &&
        !encabezado.value.contains(evento.target as Node)
    ) {
        cerrarDesplegable();
    }
}

function alEnfocar(): void {
    focoDentro.value = true;
}

function alDesenfocar(evento: FocusEvent): void {
    const siguiente = evento.relatedTarget as Node | null;

    if (!siguiente || !encabezado.value?.contains(siguiente)) {
        focoDentro.value = false;
        cerrarDesplegable();
        cerrarBusqueda();
    }
}

watch(menuAbierto, (abierto) => {
    if (abierto) {
        bloquearDesplazamiento('menu-movil');
    } else {
        liberarDesplazamiento('menu-movil');
    }
});

let quitarNavegacion: (() => void) | null = null;

onMounted(() => {
    ultimaY = window.scrollY;
    alDesplazar();
    window.addEventListener('scroll', alDesplazar, { passive: true });
    document.addEventListener('keydown', alTeclear);
    document.addEventListener('click', alClicFuera);
    quitarNavegacion = router.on('navigate', () => {
        cerrarDesplegable();
        cerrarBusqueda();
        menuAbierto.value = false;
        oculto.value = false;
    });
});

onBeforeUnmount(() => {
    cancelAnimationFrame(cuadro);

    if (temporizadorHover !== null) {
        clearTimeout(temporizadorHover);
    }

    window.removeEventListener('scroll', alDesplazar);
    document.removeEventListener('keydown', alTeclear);
    document.removeEventListener('click', alClicFuera);
    quitarNavegacion?.();
    liberarDesplazamiento('menu-movil');
});

const claseEnlace =
    'relative inline-flex h-11 items-center rounded-sm px-1 text-sm text-crema-tenue transition-colors duration-(--duracion-micro) outline-none hover:text-crema focus-visible:ring-2 focus-visible:ring-agua';
</script>

<template>
    <header
        ref="encabezado"
        class="fixed inset-x-0 top-0 z-40 text-crema transition-[translate,background-color,border-color] duration-(--duracion-lenta) ease-marca"
        :class="[
            solido
                ? 'border-b border-crema/10 bg-marino-profundo'
                : 'border-b border-transparent bg-transparent',
            oculto ? '-translate-y-full' : 'translate-y-0',
        ]"
        :data-solido="solido ? 'true' : 'false'"
        :data-oculto="oculto ? 'true' : 'false'"
        data-encabezado-publico
        @focusin="alEnfocar"
        @focusout="alDesenfocar"
    >
        <BarraAnuncios v-if="anuncios.length" :anuncios="anuncios" />

        <div
            class="contenedor-tienda flex h-18 items-center justify-between gap-6"
        >
            <Link
                :href="home()"
                class="-my-1 rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-agua"
            >
                <BrandMark :placa="false" tamano="md" prioridad />
            </Link>

            <nav
                aria-label="Principal"
                class="hidden flex-1 items-center gap-7 pl-6 lg:flex"
            >
                <template
                    v-for="(elemento, indice) in elementos"
                    :key="elemento.href"
                >
                    <div
                        v-if="elemento.hijos?.length"
                        class="relative"
                        @mouseenter="abrirPorHover(indice)"
                        @mouseleave="cerrarPorHover"
                    >
                        <button
                            :ref="
                                (el) => {
                                    if (el)
                                        botonesDesplegable[indice] =
                                            el as HTMLButtonElement;
                                }
                            "
                            type="button"
                            :class="claseEnlace"
                            class="gap-1"
                            :aria-expanded="desplegableAbierto === indice"
                            :aria-controls="`desplegable-${indice}`"
                            @click="alternarDesplegable(indice)"
                            @keydown.down.prevent="enfocarPrimerHijo(indice)"
                        >
                            {{ elemento.titulo }}
                            <ChevronDown
                                class="size-3.5 transition-transform duration-(--duracion-micro)"
                                :class="
                                    desplegableAbierto === indice
                                        ? 'rotate-180'
                                        : ''
                                "
                                aria-hidden="true"
                            />
                            <span
                                v-if="estaActivoPublico(elemento, urlActual)"
                                class="absolute inset-x-1 bottom-2 h-px bg-agua"
                                aria-hidden="true"
                            />
                        </button>
                        <div
                            v-show="desplegableAbierto === indice"
                            :id="`desplegable-${indice}`"
                            class="absolute top-full left-0 min-w-64 border border-crema/10 bg-marino-profundo py-2"
                        >
                            <ul>
                                <li
                                    v-for="hijo in elemento.hijos"
                                    :key="hijo.href"
                                >
                                    <Link
                                        :href="hijo.href"
                                        class="flex min-h-11 flex-col justify-center px-4 py-2 text-sm text-crema-tenue outline-none hover:bg-crema/5 hover:text-crema focus-visible:bg-crema/5 focus-visible:text-crema"
                                        :aria-current="
                                            estaActivoPublico(hijo, urlActual)
                                                ? 'page'
                                                : undefined
                                        "
                                    >
                                        <span>{{ hijo.titulo }}</span>
                                        <span
                                            v-if="hijo.descripcion"
                                            class="text-xs text-crema-tenue"
                                            >{{ hijo.descripcion }}</span
                                        >
                                    </Link>
                                </li>
                            </ul>
                        </div>
                    </div>
                    <Link
                        v-else
                        :href="elemento.href"
                        :class="claseEnlace"
                        :aria-current="
                            estaActivoPublico(elemento, urlActual)
                                ? 'page'
                                : undefined
                        "
                    >
                        {{ elemento.titulo }}
                        <span
                            v-if="estaActivoPublico(elemento, urlActual)"
                            class="absolute inset-x-1 bottom-2 h-px bg-agua"
                            aria-hidden="true"
                        />
                    </Link>
                </template>
            </nav>

            <div class="flex items-center gap-1 sm:gap-3">
                <button
                    v-if="busquedaUrl"
                    ref="botonBusqueda"
                    type="button"
                    class="inline-flex size-11 items-center justify-center rounded-sm text-crema-tenue outline-none hover:text-crema focus-visible:ring-2 focus-visible:ring-agua"
                    :aria-label="busquedaAbierta ? 'Cerrar búsqueda' : 'Buscar'"
                    :aria-expanded="busquedaAbierta"
                    aria-controls="buscador-publico"
                    data-boton-busqueda
                    @click="
                        busquedaAbierta ? cerrarBusqueda(true) : abrirBusqueda()
                    "
                >
                    <X
                        v-if="busquedaAbierta"
                        class="size-5"
                        aria-hidden="true"
                    />
                    <Search v-else class="size-5" aria-hidden="true" />
                </button>
                <Link
                    v-if="carritoUrl"
                    :href="carritoUrl"
                    class="relative inline-flex size-11 items-center justify-center rounded-sm text-crema-tenue outline-none hover:text-crema focus-visible:ring-2 focus-visible:ring-agua"
                    :aria-label="
                        carritoCantidad
                            ? `Carrito, ${carritoCantidad} artículos`
                            : 'Carrito'
                    "
                >
                    <ShoppingBag class="size-5" aria-hidden="true" />
                    <span
                        v-if="carritoCantidad"
                        class="absolute top-1.5 right-1 min-w-4 rounded-full bg-turquesa px-1 text-center font-mono text-2xs leading-4 text-marino"
                        aria-hidden="true"
                        data-numerico
                        >{{ carritoCantidad }}</span
                    >
                </Link>

                <nav
                    aria-label="Cuenta"
                    class="hidden items-center gap-5 lg:flex"
                >
                    <template v-if="usuario">
                        <Link
                            v-if="accesoErp"
                            :href="panel()"
                            :class="claseEnlace"
                            >ERP</Link
                        >
                        <Link :href="inicioCuenta()" :class="claseEnlace"
                            >Mi cuenta</Link
                        >
                    </template>
                    <template v-else>
                        <Link :href="login()" :class="claseEnlace"
                            >Ingresar</Link
                        >
                        <Link
                            :href="register()"
                            class="inline-flex h-10 items-center rounded-md border border-crema/30 px-4 text-sm text-crema transition-colors duration-(--duracion-micro) outline-none hover:border-agua hover:text-agua focus-visible:ring-2 focus-visible:ring-agua"
                            >Crear cuenta</Link
                        >
                    </template>
                </nav>

                <MenuMovilPublico
                    v-model:abierto="menuAbierto"
                    :elementos="elementos"
                    :url-actual="urlActual"
                    class="lg:hidden"
                />
            </div>
        </div>

        <div
            v-if="busquedaUrl && busquedaAbierta"
            id="buscador-publico"
            class="border-t border-crema/10 bg-marino-profundo"
        >
            <form
                role="search"
                method="get"
                :action="busquedaUrl"
                class="contenedor-tienda flex items-center gap-3 py-3"
                @submit.prevent="enviarBusqueda"
            >
                <label for="busqueda-publica" class="sr-only"
                    >Buscar productos</label
                >
                <input
                    id="busqueda-publica"
                    ref="campoBusqueda"
                    v-model="textoBusqueda"
                    name="q"
                    type="search"
                    maxlength="100"
                    autocomplete="off"
                    enterkeyhint="search"
                    placeholder="Buscar productos"
                    class="h-11 min-w-0 flex-1 rounded-md border border-crema/20 bg-transparent px-3 text-base text-crema outline-none placeholder:text-crema-tenue focus-visible:border-agua focus-visible:ring-2 focus-visible:ring-agua/40"
                />
                <button
                    type="submit"
                    class="inline-flex h-11 shrink-0 items-center rounded-md bg-turquesa px-4 text-sm font-medium text-marino outline-none hover:bg-agua focus-visible:ring-2 focus-visible:ring-crema"
                >
                    Buscar
                </button>
            </form>
        </div>
    </header>
</template>
