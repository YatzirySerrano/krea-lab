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
            preserve-scroll
            class="rounded-md border px-3 py-1.5 hover:bg-accent"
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
            class="rounded-md border px-3 py-1.5 hover:bg-accent"
            rel="next"
            >Siguiente</Link
        >
        <span v-else />
    </nav>
</template>
