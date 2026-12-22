<script setup lang="ts">
import { ref } from 'vue';
import EnvolturaSeccion from '@/components/marca/secciones/EnvolturaSeccion.vue';
import { useGsap } from '@/composables/useGsap';
import type { SeccionMarquee } from '@/types/contenido';

/**
 * Marquee editorial de dos líneas (sólida y contorno) en sentidos opuestos,
 * ≈38 s por ciclo, lineal. La velocidad se modula con moderación según la
 * velocidad de desplazamiento y se detiene fuera del viewport. Con movimiento
 * reducido (o sin JS) queda estático. Los lectores de pantalla leen el texto una vez.
 */
defineProps<{ seccion: SeccionMarquee }>();

const raiz = ref<HTMLElement | null>(null);
const REPETICIONES = 4;

useGsap(raiz, ({ gsap, ScrollTrigger, raiz: elemento }) => {
    const pistas = elemento.querySelectorAll<HTMLElement>('[data-pista]');
    const tweens = Array.from(pistas, (pista, indice) =>
        gsap.fromTo(
            pista,
            { xPercent: indice === 0 ? 0 : -50 },
            {
                xPercent: indice === 0 ? -50 : 0,
                duration: 38,
                ease: 'none',
                repeat: -1,
                paused: true,
            },
        ),
    );

    let regreso: ReturnType<typeof gsap.to> | null = null;

    ScrollTrigger.create({
        trigger: elemento,
        start: 'top bottom',
        end: 'bottom top',
        onToggle: (estado) => {
            tweens.forEach((tween) =>
                estado.isActive ? tween.play() : tween.pause(),
            );
        },
        onUpdate: (estado) => {
            const factor =
                1 + Math.min(2, Math.abs(estado.getVelocity()) / 1200);

            regreso?.kill();
            tweens.forEach((tween) => tween.timeScale(factor));
            regreso = gsap.to(tweens, {
                timeScale: 1,
                duration: 0.8,
                ease: 'power2.out',
                overwrite: false,
            });
        },
    });
});
</script>

<template>
    <EnvolturaSeccion :seccion="seccion">
        <div ref="raiz" class="overflow-hidden py-12 lg:py-20" data-marquee>
            <p class="sr-only">
                {{ seccion.datos.lineaSolida }}.
                {{ seccion.datos.lineaContorno }}
            </p>
            <div aria-hidden="true" class="flex flex-col gap-2 select-none">
                <div
                    v-for="(linea, indice) in [
                        seccion.datos.lineaSolida,
                        seccion.datos.lineaContorno,
                    ]"
                    :key="indice"
                    class="flex w-max will-change-transform"
                    data-pista
                >
                    <span
                        v-for="copia in REPETICIONES * 2"
                        :key="copia"
                        class="shrink-0 pr-[0.5em] font-display text-[clamp(3rem,1.8rem+6vw,8.5rem)] leading-none font-bold tracking-[-0.03em] whitespace-nowrap"
                        :class="
                            indice === 1 ? 'texto-contorno text-sup-acento' : ''
                        "
                        >{{ linea }}</span
                    >
                </div>
            </div>
        </div>
    </EnvolturaSeccion>
</template>
