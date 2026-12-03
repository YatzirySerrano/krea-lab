<script setup lang="ts">
defineProps<{
    titulo: string;
    descripcion?: string;
}>();

defineSlots<{
    acciones?: () => unknown;
    default?: () => unknown;
}>();
</script>

<template>
    <header
        class="flex flex-col gap-3 border-b px-4 py-4 sm:flex-row sm:items-end sm:justify-between md:px-6"
    >
        <div class="min-w-0 space-y-1">
            <h1
                class="truncate text-lg leading-7 font-semibold tracking-tight text-foreground"
            >
                {{ titulo }}
            </h1>
            <p
                v-if="descripcion"
                class="max-w-prose text-compacto text-muted-foreground"
            >
                {{ descripcion }}
            </p>
            <slot />
        </div>
        <div
            v-if="$slots.acciones"
            class="flex shrink-0 flex-wrap items-center gap-2"
        >
            <slot name="acciones" />
        </div>
    </header>
</template>
