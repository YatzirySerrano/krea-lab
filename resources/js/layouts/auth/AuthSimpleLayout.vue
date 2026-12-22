<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import BrandMark from '@/components/BrandMark.vue';
import { home } from '@/routes';

withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        /** Eslogan bajo el logotipo; null lo oculta. */
        eslogan?: string | null;
    }>(),
    {
        title: '',
        description: '',
        eslogan: 'Hecho para ti',
    },
);
</script>

<template>
    <div class="grid min-h-svh bg-background lg:grid-cols-12">
        <aside
            class="superficie-marino flex items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:col-span-5 lg:flex-col lg:items-start lg:justify-between lg:px-12 lg:py-12 xl:col-span-4"
        >
            <Link
                :href="home()"
                class="rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-agua"
            >
                <span class="lg:hidden"
                    ><BrandMark :placa="false" tamano="sm"
                /></span>
                <span class="hidden lg:inline-flex"
                    ><BrandMark :placa="false" tamano="xl"
                /></span>
            </Link>
            <p
                v-if="eslogan"
                class="text-sm font-light tracking-wide text-sup-texto-2 lg:text-xl"
            >
                {{ eslogan }}
            </p>
        </aside>

        <main
            class="flex items-start justify-center px-4 py-10 sm:px-6 lg:col-span-7 lg:items-center lg:py-16 xl:col-span-8"
        >
            <div class="flex w-full max-w-sm flex-col gap-8">
                <div class="space-y-2">
                    <h1
                        class="font-display text-3xl leading-tight font-semibold tracking-tight text-balance"
                    >
                        {{ title }}
                    </h1>
                    <p v-if="description" class="text-sm text-muted-foreground">
                        {{ description }}
                    </p>
                </div>
                <slot />
            </div>
        </main>
    </div>
</template>
