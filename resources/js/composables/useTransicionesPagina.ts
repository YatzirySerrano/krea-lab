import { router } from '@inertiajs/vue3';
import type { PendingVisit } from '@inertiajs/core';
import { nextTick, onBeforeUnmount, onMounted } from 'vue';
import type { Ref } from 'vue';
import {
    prefiereMovimientoReducido,
    refrescarScrollTrigger,
} from '@/composables/useGsap';
import { recalcularDesplazamiento } from '@/composables/useSiteMotion';

const CURVA_ENTRADA = 'cubic-bezier(0.22, 1, 0.36, 1)';

/**
 * Una visita cambia de página (y merece transición) solo si es GET, completa,
 * sin preservar estado/scroll (filtros) y hacia otra ruta.
 */
function esCambioDePagina(visita: PendingVisit): boolean {
    return (
        visita.method === 'get' &&
        !visita.prefetch &&
        visita.only.length === 0 &&
        visita.except.length === 0 &&
        !visita.preserveState &&
        !visita.preserveScroll &&
        visita.url.pathname !== window.location.pathname
    );
}

/**
 * Transiciones entre páginas dentro del layout público persistente:
 * salida fade 120 ms al iniciar la visita, entrada fade + 6 px 240 ms al navegar.
 * No anima recargas parciales, filtros (preserveState/preserveScroll) ni con
 * movimiento reducido. Tras navegar recalcula ScrollTrigger y Lenis.
 */
export function useTransicionesPagina(
    contenedor: Ref<HTMLElement | null>,
): void {
    const remover: Array<() => void> = [];
    let saliendo: Animation | null = null;
    let rutaAnterior = '';

    function cancelarSalida(): void {
        saliendo?.cancel();
        saliendo = null;
    }

    function animarEntrada(): void {
        const elemento = contenedor.value;

        if (!elemento || prefiereMovimientoReducido()) {
            return;
        }

        elemento.animate(
            [
                { opacity: 0, transform: 'translateY(6px)' },
                { opacity: 1, transform: 'none' },
            ],
            { duration: 240, easing: CURVA_ENTRADA },
        );
    }

    onMounted(() => {
        rutaAnterior = window.location.pathname;

        remover.push(
            router.on('start', (evento) => {
                const elemento = contenedor.value;

                if (
                    !elemento ||
                    prefiereMovimientoReducido() ||
                    !esCambioDePagina(evento.detail.visit)
                ) {
                    return;
                }

                cancelarSalida();
                saliendo = elemento.animate([{ opacity: 1 }, { opacity: 0 }], {
                    duration: 120,
                    easing: 'ease-out',
                    fill: 'forwards',
                });
            }),
        );

        remover.push(
            router.on('navigate', (evento) => {
                const ruta = new URL(
                    evento.detail.page.url,
                    window.location.href,
                ).pathname;
                const cambioDeRuta = ruta !== rutaAnterior;
                const habiaSalida = saliendo !== null;

                rutaAnterior = ruta;
                cancelarSalida();

                if (
                    habiaSalida ||
                    (evento.detail.type === 'history' && cambioDeRuta)
                ) {
                    animarEntrada();
                }

                // Los ScrollTriggers de la página anterior ya se revirtieron al desmontar.
                void nextTick(() => {
                    requestAnimationFrame(() => {
                        recalcularDesplazamiento();
                        refrescarScrollTrigger();
                    });
                });
            }),
        );

        // Visita cancelada, interrumpida o fallida: nunca dejar el contenido oculto.
        // Si se completó, `navigate` restaura; el temporizador es solo una red de seguridad.
        remover.push(
            router.on('finish', (evento) => {
                const visita = evento.detail.visit;

                if (
                    visita.cancelled ||
                    visita.interrupted ||
                    !visita.completed
                ) {
                    cancelarSalida();
                } else if (saliendo !== null) {
                    const pendiente = saliendo;

                    setTimeout(() => {
                        if (saliendo === pendiente) {
                            cancelarSalida();
                        }
                    }, 400);
                }
            }),
        );
    });

    onBeforeUnmount(() => {
        cancelarSalida();
        remover.splice(0).forEach((quitar) => quitar());
    });
}
