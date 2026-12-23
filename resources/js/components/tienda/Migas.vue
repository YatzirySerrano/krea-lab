<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Miga } from '@/types/tienda';

defineProps<{ migas: Miga[] }>();
</script>

<template>
    <nav v-if="migas.length > 1" aria-label="Ruta de navegación">
        <ol
            class="flex flex-wrap items-center gap-1 text-xs text-muted-foreground"
        >
            <li
                v-for="(miga, indice) in migas"
                :key="miga.url"
                class="flex items-center gap-1"
            >
                <span v-if="indice > 0" aria-hidden="true">/</span>
                <span
                    v-if="indice === migas.length - 1"
                    aria-current="page"
                    class="text-foreground"
                    >{{ miga.nombre }}</span
                >
                <Link
                    v-else
                    :href="miga.url"
                    prefetch
                    class="inline-flex min-h-11 items-center rounded-sm outline-none hover:text-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring sm:min-h-6"
                    >{{ miga.nombre }}</Link
                >
            </li>
        </ol>
    </nav>
</template>
