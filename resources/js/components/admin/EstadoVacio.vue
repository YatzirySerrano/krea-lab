<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';
import { Inbox } from '@lucide/vue';

withDefaults(
    defineProps<{
        titulo: string;
        descripcion?: string;
        icono?: LucideIcon;
    }>(),
    {
        icono: () => Inbox,
    },
);

defineSlots<{
    acciones?: () => unknown;
}>();
</script>

<template>
    <div
        class="flex flex-col items-center justify-center gap-3 px-6 py-12 text-center"
        role="status"
    >
        <div
            class="flex size-9 items-center justify-center rounded-md border bg-surface text-muted-foreground"
            aria-hidden="true"
        >
            <component :is="icono" class="size-4" />
        </div>
        <div class="max-w-sm space-y-1">
            <p class="text-sm font-medium text-foreground">{{ titulo }}</p>
            <p v-if="descripcion" class="text-compacto text-muted-foreground">
                {{ descripcion }}
            </p>
        </div>
        <div
            v-if="$slots.acciones"
            class="mt-1 flex flex-wrap items-center justify-center gap-2"
        >
            <slot name="acciones" />
        </div>
    </div>
</template>
