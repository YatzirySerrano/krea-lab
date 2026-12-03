<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import BrandMark from '@/components/BrandMark.vue';
import { home, login, register } from '@/routes';
import { panel } from '@/routes/admin';
import { inicio as inicioCuenta } from '@/routes/cuenta';

const page = usePage();
const usuario = computed(() => page.props.auth.user);
const accesoErp = computed(() => page.props.auth.accesoErp === true);

const claseEnlace =
    'rounded-sm text-sm text-muted-foreground transition-colors duration-(--duracion-rapida) outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50';
</script>

<template>
    <header class="border-b">
        <div
            class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-4 px-4 sm:px-6"
        >
            <Link
                :href="home()"
                class="rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
            >
                <BrandMark />
            </Link>

            <nav aria-label="Cuenta" class="flex items-center gap-4 sm:gap-6">
                <template v-if="usuario">
                    <Link v-if="accesoErp" :href="panel()" :class="claseEnlace"
                        >ERP</Link
                    >
                    <Link :href="inicioCuenta()" :class="claseEnlace"
                        >Mi cuenta</Link
                    >
                </template>
                <template v-else>
                    <Link :href="login()" :class="claseEnlace">Ingresar</Link>
                    <Link
                        :href="register()"
                        class="inline-flex h-8 items-center rounded-md border border-border-strong px-3 text-sm text-foreground transition-colors duration-(--duracion-rapida) outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring/50"
                        >Crear cuenta</Link
                    >
                </template>
            </nav>
        </div>
    </header>
</template>
