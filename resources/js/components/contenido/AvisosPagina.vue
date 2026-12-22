<script setup lang="ts">
/**
 * Avisos de estado de una página del CMS: vista previa del borrador y aprobación legal pendiente.
 */
defineProps<{
    vistaPrevia: boolean;
    pendienteAprobacion: boolean;
}>();
</script>

<template>
    <div v-if="vistaPrevia || pendienteAprobacion" class="flex flex-col">
        <p
            v-if="vistaPrevia"
            role="status"
            class="bg-foreground px-4 py-2 text-center text-xs font-medium text-background"
        >
            Vista previa del borrador. No es visible para el público.
        </p>
        <p
            v-if="pendienteAprobacion"
            role="note"
            class="border-b border-warning/40 bg-warning/10 px-4 py-3 text-center text-sm text-foreground"
        >
            Este documento está pendiente de aprobación y puede cambiar.
        </p>
    </div>
</template>
