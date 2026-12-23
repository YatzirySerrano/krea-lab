<script setup lang="ts">
/**
 * Estado vacío honesto de la tienda y del portal: dice qué falta sin inventar contenido.
 * Divisores de 1 px (sin tarjeta). Las acciones llegan por el slot.
 */
withDefaults(
    defineProps<{
        titulo: string;
        descripcion?: string | null;
        etiqueta?: 'h2' | 'h3' | 'p';
    }>(),
    { descripcion: null, etiqueta: 'p' },
);
</script>

<template>
    <div
        class="flex flex-col items-start gap-3 border-y border-sup-borde py-14"
        data-estado-vacio
    >
        <component :is="etiqueta" class="font-display text-xl font-semibold">
            {{ titulo }}
        </component>
        <p
            v-if="descripcion"
            class="max-w-xl text-comercial text-muted-foreground"
        >
            {{ descripcion }}
        </p>
        <div v-if="$slots.default" class="mt-2 flex flex-wrap gap-3">
            <slot />
        </div>
    </div>
</template>
