<script setup lang="ts">
/** Banda visible cuando la pasarela activa es el simulador local: ningún pago es real. */
</script>

<template>
    <div
        role="status"
        class="border-y border-warning bg-warning-subtle px-4 py-2 text-center text-sm font-semibold tracking-wide text-warning-foreground uppercase"
        data-modo-simulado
    >
        Modo simulado · ningún cargo es real
    </div>
</template>
