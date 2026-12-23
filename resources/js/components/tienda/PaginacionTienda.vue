<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { PaginadorTienda } from '@/types/tienda';

defineProps<{
    paginador: Pick<
        PaginadorTienda<unknown>,
        'current_page' | 'last_page' | 'prev_page_url' | 'next_page_url'
    >;
}>();
</script>

<template>
    <nav
        v-if="paginador.last_page > 1"
        aria-label="Paginación"
        class="flex items-center justify-between gap-4 border-t pt-6 text-sm"
    >
        <Link
            v-if="paginador.prev_page_url"
            :href="paginador.prev_page_url"
            class="inline-flex h-11 items-center rounded-md border border-input px-4 outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
            rel="prev"
            >Anterior</Link
        >
        <span v-else />
        <span class="text-muted-foreground tabular-nums">
            Página {{ paginador.current_page }} de {{ paginador.last_page }}
        </span>
        <Link
            v-if="paginador.next_page_url"
            :href="paginador.next_page_url"
            class="inline-flex h-11 items-center rounded-md border border-input px-4 outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
            rel="next"
            >Siguiente</Link
        >
        <span v-else />
    </nav>
</template>
