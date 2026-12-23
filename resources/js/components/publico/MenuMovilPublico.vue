<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Menu, X } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import BrandMark from '@/components/BrandMark.vue';
import { estaActivoPublico } from '@/lib/navegacionPublica';
import type { ElementoNavegacionPublica } from '@/lib/navegacionPublica';
import { home, login, register } from '@/routes';
// Acción del controlador (archivo propio): el índice `@/routes/admin` arrastraría todas las rutas del ERP.
import panel from '@/actions/App/Http/Controllers/Admin/PanelController';
import { inicio as inicioCuenta } from '@/routes/cuenta';

/**
 * Menú móvil a pantalla completa: diálogo modal con trampa de foco, cierre con
 * Escape y restauración del foco al botón que lo abrió.
 */
defineProps<{
    elementos: ElementoNavegacionPublica[];
    urlActual: string;
}>();

const abierto = defineModel<boolean>('abierto', { default: false });

const page = usePage();
const usuario = computed(() => page.props.auth?.user ?? null);
const accesoErp = computed(() => page.props.auth?.accesoErp === true);

const boton = ref<HTMLButtonElement | null>(null);
const dialogo = ref<HTMLElement | null>(null);

const SELECTOR_ENFOCABLE =
    'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])';

function enfocables(): HTMLElement[] {
    return Array.from(
        dialogo.value?.querySelectorAll<HTMLElement>(SELECTOR_ENFOCABLE) ?? [],
    );
}

function alTeclear(evento: KeyboardEvent): void {
    if (evento.key === 'Escape') {
        evento.preventDefault();
        abierto.value = false;

        return;
    }

    if (evento.key !== 'Tab') {
        return;
    }

    const lista = enfocables();
    const primero = lista[0];
    const ultimo = lista[lista.length - 1];

    if (!primero || !ultimo) {
        return;
    }

    if (evento.shiftKey && document.activeElement === primero) {
        evento.preventDefault();
        ultimo.focus();
    } else if (!evento.shiftKey && document.activeElement === ultimo) {
        evento.preventDefault();
        primero.focus();
    }
}

watch(abierto, async (valor) => {
    document.documentElement.style.overflow = valor ? 'hidden' : '';

    if (valor) {
        await nextTick();
        enfocables()[1]?.focus();
    } else {
        boton.value?.focus({ preventScroll: true });
    }
});

onBeforeUnmount(() => {
    document.documentElement.style.overflow = '';
});

const claseGrande =
    'block py-3 font-display text-[clamp(2rem,1.4rem+3vw,3rem)] leading-tight font-semibold tracking-tight text-crema outline-none focus-visible:text-agua';
const claseSecundaria =
    'inline-flex min-h-11 items-center text-base text-crema-tenue outline-none hover:text-crema focus-visible:text-agua focus-visible:underline';
</script>

<template>
    <div>
        <button
            ref="boton"
            type="button"
            class="inline-flex size-11 items-center justify-center rounded-sm text-crema outline-none focus-visible:ring-2 focus-visible:ring-agua"
            :aria-expanded="abierto"
            aria-controls="menu-movil-publico"
            aria-label="Abrir menú"
            @click="abierto = true"
        >
            <Menu class="size-6" aria-hidden="true" />
        </button>

        <Teleport to="body">
            <Transition
                enter-active-class="transition-opacity duration-(--duracion-lenta) ease-marca"
                enter-from-class="opacity-0"
                leave-active-class="transition-opacity duration-(--duracion-rapida)"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="abierto"
                    id="menu-movil-publico"
                    ref="dialogo"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Menú"
                    class="fixed inset-0 z-50 flex flex-col overflow-y-auto bg-marino-profundo text-crema"
                    data-lenis-prevent
                    @keydown="alTeclear"
                >
                    <div
                        class="contenedor-tienda flex h-18 shrink-0 items-center justify-between"
                    >
                        <Link
                            :href="home()"
                            class="rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-agua"
                            @click="abierto = false"
                        >
                            <BrandMark :placa="false" tamano="md" />
                        </Link>
                        <button
                            type="button"
                            class="inline-flex size-11 items-center justify-center rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-agua"
                            aria-label="Cerrar menú"
                            @click="abierto = false"
                        >
                            <X class="size-6" aria-hidden="true" />
                        </button>
                    </div>

                    <nav
                        aria-label="Principal"
                        class="contenedor-tienda flex flex-1 flex-col justify-between gap-10 pt-6 pb-10"
                    >
                        <ul
                            class="divide-y divide-crema/10 border-y border-crema/10"
                        >
                            <template
                                v-for="elemento in elementos"
                                :key="elemento.href"
                            >
                                <li>
                                    <Link
                                        :href="elemento.href"
                                        :class="claseGrande"
                                        :aria-current="
                                            estaActivoPublico(
                                                elemento,
                                                urlActual,
                                            )
                                                ? 'page'
                                                : undefined
                                        "
                                    >
                                        {{ elemento.titulo }}
                                    </Link>
                                    <ul
                                        v-if="elemento.hijos?.length"
                                        class="pb-4"
                                    >
                                        <li
                                            v-for="hijo in elemento.hijos"
                                            :key="hijo.href"
                                        >
                                            <Link
                                                :href="hijo.href"
                                                :class="claseSecundaria"
                                                >{{ hijo.titulo }}</Link
                                            >
                                        </li>
                                    </ul>
                                </li>
                            </template>
                        </ul>

                        <ul class="flex flex-col gap-1">
                            <template v-if="usuario">
                                <li v-if="accesoErp">
                                    <Link
                                        :href="panel()"
                                        :class="claseSecundaria"
                                        >ERP</Link
                                    >
                                </li>
                                <li>
                                    <Link
                                        :href="inicioCuenta()"
                                        :class="claseSecundaria"
                                        >Mi cuenta</Link
                                    >
                                </li>
                            </template>
                            <template v-else>
                                <li>
                                    <Link
                                        :href="login()"
                                        :class="claseSecundaria"
                                        >Ingresar</Link
                                    >
                                </li>
                                <li>
                                    <Link
                                        :href="register()"
                                        :class="claseSecundaria"
                                        >Crear cuenta</Link
                                    >
                                </li>
                            </template>
                        </ul>
                    </nav>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>
