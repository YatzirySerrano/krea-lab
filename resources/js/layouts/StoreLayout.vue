<script setup lang="ts">
import EncabezadoPublico from '@/components/publico/EncabezadoPublico.vue';
import PiePublico from '@/components/publico/PiePublico.vue';
import { Toaster } from '@/components/ui/sonner';
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background text-foreground">
        <EncabezadoPublico />
        <main class="flex flex-1 flex-col">
            <slot />
        </main>
        <PiePublico />
        <Toaster position="bottom-center" />
    </div>
</template>
