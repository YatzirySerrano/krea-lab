<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    CreditCard,
    FileText,
    House,
    MapPin,
    Package,
    LogOut,
    Palette,
    RotateCcw,
    ShieldCheck,
    ShieldPlus,
    UserRound,
} from '@lucide/vue';
import EncabezadoPublico from '@/components/publico/EncabezadoPublico.vue';
import PiePublico from '@/components/publico/PiePublico.vue';
import { Toaster } from '@/components/ui/sonner';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { logout } from '@/routes';
import { edit as editarApariencia } from '@/routes/appearance';
import { inicio } from '@/routes/cuenta';
import { index as cotizaciones } from '@/routes/cuenta/cotizaciones';
import { index as direcciones } from '@/routes/cuenta/direcciones';
import { index as pagos } from '@/routes/cuenta/pagos';
import { index as pedidos } from '@/routes/cuenta/pedidos';
import { index as devoluciones } from '@/routes/cuenta/devoluciones';
import { index as garantias } from '@/routes/cuenta/garantias';
import { edit as editarPerfil } from '@/routes/profile';
import { edit as editarSeguridad } from '@/routes/security';

const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

const navegacion = [
    { titulo: 'Inicio', href: inicio(), icono: House, exacto: true },
    { titulo: 'Pedidos', href: pedidos(), icono: Package, exacto: false },
    { titulo: 'Pagos', href: pagos(), icono: CreditCard, exacto: false },
    {
        titulo: 'Cotizaciones',
        href: cotizaciones(),
        icono: FileText,
        exacto: false,
    },
    {
        titulo: 'Devoluciones',
        href: devoluciones(),
        icono: RotateCcw,
        exacto: false,
    },
    {
        titulo: 'Garantías',
        href: garantias(),
        icono: ShieldPlus,
        exacto: false,
    },
    {
        titulo: 'Direcciones',
        href: direcciones(),
        icono: MapPin,
        exacto: false,
    },
    { titulo: 'Perfil', href: editarPerfil(), icono: UserRound, exacto: false },
    {
        titulo: 'Seguridad',
        href: editarSeguridad(),
        icono: ShieldCheck,
        exacto: false,
    },
    {
        titulo: 'Apariencia',
        href: editarApariencia(),
        icono: Palette,
        exacto: false,
    },
];

function estaActivo(elemento: (typeof navegacion)[number]): boolean {
    return elemento.exacto
        ? isCurrentUrl(elemento.href)
        : isCurrentOrParentUrl(elemento.href);
}

function cerrarSesion(): void {
    router.flushAll();
}
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background text-foreground">
        <a
            href="#contenido"
            class="fixed top-2 left-2 z-[60] -translate-y-24 rounded-md bg-turquesa px-4 py-3 text-sm font-medium text-marino outline-none focus-visible:translate-y-0 focus-visible:ring-2 focus-visible:ring-marino"
            >Saltar al contenido</a
        >
        <EncabezadoPublico :ocultable="false" />

        <div
            class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 px-4 pt-[calc(var(--altura-encabezado)+1.5rem)] pb-10 sm:px-6 md:flex-row md:gap-10 md:pt-[calc(var(--altura-encabezado)+2.5rem)] md:pb-16"
        >
            <aside class="md:w-48 md:shrink-0">
                <nav
                    aria-label="Mi cuenta"
                    class="-mx-4 flex gap-1 overflow-x-auto border-b px-4 pb-2 md:mx-0 md:flex-col md:border-b-0 md:px-0 md:pb-0"
                >
                    <Link
                        v-for="elemento in navegacion"
                        :key="elemento.titulo"
                        :href="elemento.href"
                        :aria-current="
                            estaActivo(elemento) ? 'page' : undefined
                        "
                        class="relative inline-flex h-11 shrink-0 items-center gap-2 rounded-md px-3 text-sm whitespace-nowrap transition-colors duration-(--duracion-rapida) outline-none focus-visible:ring-2 focus-visible:ring-ring md:h-10"
                        :class="
                            estaActivo(elemento)
                                ? 'bg-brand-subtle font-medium text-foreground md:shadow-[inset_2px_0_0_var(--brand)]'
                                : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                        "
                    >
                        <component
                            :is="elemento.icono"
                            class="size-4"
                            aria-hidden="true"
                        />
                        {{ elemento.titulo }}
                    </Link>
                    <Link
                        :href="logout()"
                        as="button"
                        class="inline-flex h-11 shrink-0 items-center gap-2 rounded-md px-3 text-sm whitespace-nowrap text-muted-foreground transition-colors duration-(--duracion-rapida) outline-none hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring md:mt-4 md:h-10"
                        data-test="cuenta-cerrar-sesion"
                        @click="cerrarSesion"
                    >
                        <LogOut class="size-4" aria-hidden="true" />
                        Cerrar sesión
                    </Link>
                </nav>
            </aside>

            <main
                id="contenido"
                tabindex="-1"
                class="min-w-0 flex-1 outline-none"
            >
                <slot />
            </main>
        </div>

        <PiePublico />
        <Toaster position="bottom-center" />
    </div>
</template>
