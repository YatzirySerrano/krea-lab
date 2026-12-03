<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { House, LogOut, Palette, ShieldCheck, UserRound } from '@lucide/vue';
import EncabezadoPublico from '@/components/publico/EncabezadoPublico.vue';
import PiePublico from '@/components/publico/PiePublico.vue';
import { Toaster } from '@/components/ui/sonner';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { logout } from '@/routes';
import { edit as editarApariencia } from '@/routes/appearance';
import { inicio } from '@/routes/cuenta';
import { edit as editarPerfil } from '@/routes/profile';
import { edit as editarSeguridad } from '@/routes/security';

const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

const navegacion = [
    { titulo: 'Inicio', href: inicio(), icono: House, exacto: true },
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
        <EncabezadoPublico />

        <div
            class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 px-4 py-6 sm:px-6 md:flex-row md:gap-10 md:py-10"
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
                        class="inline-flex h-8 shrink-0 items-center gap-2 rounded-md px-2.5 text-sm whitespace-nowrap transition-colors duration-(--duracion-rapida) outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
                        :class="
                            estaActivo(elemento)
                                ? 'bg-accent font-medium text-foreground'
                                : 'text-muted-foreground hover:bg-accent/60 hover:text-foreground'
                        "
                    >
                        <component :is="elemento.icono" class="size-4" />
                        {{ elemento.titulo }}
                    </Link>
                    <Link
                        :href="logout()"
                        as="button"
                        class="inline-flex h-8 shrink-0 items-center gap-2 rounded-md px-2.5 text-sm whitespace-nowrap text-muted-foreground transition-colors duration-(--duracion-rapida) outline-none hover:bg-accent/60 hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50 md:mt-4"
                        data-test="cuenta-cerrar-sesion"
                        @click="cerrarSesion"
                    >
                        <LogOut class="size-4" />
                        Cerrar sesión
                    </Link>
                </nav>
            </aside>

            <main class="min-w-0 flex-1">
                <slot />
            </main>
        </div>

        <PiePublico />
        <Toaster position="bottom-center" />
    </div>
</template>
