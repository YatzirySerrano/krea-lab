<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import RenderizadorSecciones from '@/components/marca/RenderizadorSecciones.vue';
import StoreLayout from '@/layouts/StoreLayout.vue';
import type { SeccionContenido } from '@/types/contenido';

/**
 * Muestrario técnico de los componentes editoriales de marca.
 *
 * NO tiene ruta en la aplicación: solo lo montan las pruebas de navegador
 * (tests/Browser/MarcaTest.php) con secciones de ejemplo, para verificar que cada
 * tipo del contrato CMS se renderiza sin errores, sin desborde horizontal y
 * visible con movimiento reducido.
 */
defineOptions({
    layout: [StoreLayout, { encabezadoTransparente: true }],
});

defineProps<{ secciones: SeccionContenido[] }>();
</script>

<template>
    <Head title="Muestrario de marca" />
    <RenderizadorSecciones :secciones="secciones" />
</template>
