<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { NodoCategoria } from '@/types/tienda';

defineOptions({ name: 'NodoCategorias' });

defineProps<{
    nodos: NodoCategoria[];
    activa: string | null;
}>();
</script>

<template>
    <ul class="flex flex-col">
        <li v-for="nodo in nodos" :key="nodo.id" class="flex flex-col">
            <Link
                :href="nodo.url"
                prefetch
                class="inline-flex min-h-11 items-center rounded-sm outline-none hover:text-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring lg:min-h-8"
                :class="
                    activa === nodo.slug
                        ? 'font-medium text-foreground'
                        : 'text-muted-foreground'
                "
                :aria-current="activa === nodo.slug ? 'page' : undefined"
                >{{ nodo.nombre }}</Link
            >
            <NodoCategorias
                v-if="nodo.hijas.length"
                :nodos="nodo.hijas"
                :activa="activa"
                class="ml-3 border-l pl-3"
            />
        </li>
    </ul>
</template>
