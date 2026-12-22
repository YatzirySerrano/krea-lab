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
    <ul class="flex flex-col gap-1.5">
        <li v-for="nodo in nodos" :key="nodo.id" class="flex flex-col gap-1.5">
            <Link
                :href="nodo.url"
                class="hover:text-foreground hover:underline"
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
