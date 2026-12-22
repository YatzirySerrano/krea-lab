<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Progreso de lectura de la página (línea fina superior, verde agua).
 * Decorativa (aria-hidden): avanza solo con el desplazamiento, sin animación
 * propia, para no confundirse con la barra de carga de Inertia.
 */
const barra = ref<HTMLElement | null>(null);
let cuadro = 0;

function actualizar(): void {
    cancelAnimationFrame(cuadro);
    cuadro = requestAnimationFrame(() => {
        const elemento = barra.value;

        if (!elemento) {
            return;
        }

        const recorrido =
            document.documentElement.scrollHeight - window.innerHeight;
        const progreso =
            recorrido > 0
                ? Math.min(1, Math.max(0, window.scrollY / recorrido))
                : 0;

        elemento.style.transform = `scaleX(${progreso.toFixed(4)})`;
    });
}

onMounted(() => {
    actualizar();
    window.addEventListener('scroll', actualizar, { passive: true });
    window.addEventListener('resize', actualizar, { passive: true });
});

onBeforeUnmount(() => {
    cancelAnimationFrame(cuadro);
    window.removeEventListener('scroll', actualizar);
    window.removeEventListener('resize', actualizar);
});
</script>

<template>
    <div
        class="pointer-events-none fixed inset-x-0 top-0 z-50 h-0.5 overflow-hidden"
        data-progreso-lectura
        aria-hidden="true"
    >
        <div
            ref="barra"
            class="h-full w-full origin-left scale-x-0 bg-agua will-change-transform"
        />
    </div>
</template>
