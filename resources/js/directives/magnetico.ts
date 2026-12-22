import type { Directive } from 'vue';

/**
 * v-magnetico — el elemento se desplaza hacia el puntero (10–20 % de la distancia
 * al centro) y vuelve a su sitio al salir.
 *
 * Solo escritorio con puntero fino y sin movimiento reducido. NO usar en formularios,
 * checkout, ERP ni acciones destructivas.
 *
 *   <a v-magnetico href="…">…</a>
 *   <a v-magnetico="0.2" href="…">…</a>      (intensidad 0.1–0.2)
 *   <a v-magnetico="false" href="…">…</a>    (desactivado)
 */
type ElementoMagnetico = HTMLElement & { __limpiarMagnetico?: () => void };

function habilitado(): boolean {
    return (
        typeof window !== 'undefined' &&
        window.matchMedia('(hover: hover) and (pointer: fine)').matches &&
        !window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
}

export function aplicarMagnetismo(
    elemento: HTMLElement,
    intensidad = 0.15,
): () => void {
    if (!habilitado()) {
        return () => {};
    }

    const factor = Math.min(0.2, Math.max(0.1, intensidad));
    let cuadro = 0;

    elemento.style.transition =
        'translate var(--duracion-lenta) var(--curva-marca-resorte)';

    function mover(evento: PointerEvent): void {
        cancelAnimationFrame(cuadro);
        cuadro = requestAnimationFrame(() => {
            const rect = elemento.getBoundingClientRect();
            const x = (evento.clientX - (rect.left + rect.width / 2)) * factor;
            const y = (evento.clientY - (rect.top + rect.height / 2)) * factor;

            elemento.style.transitionDuration = '120ms';
            elemento.style.translate = `${x.toFixed(2)}px ${y.toFixed(2)}px`;
        });
    }

    function salir(): void {
        cancelAnimationFrame(cuadro);
        elemento.style.transitionDuration = '';
        elemento.style.translate = '';
    }

    elemento.addEventListener('pointermove', mover);
    elemento.addEventListener('pointerleave', salir);
    elemento.addEventListener('blur', salir);

    return () => {
        salir();
        elemento.removeEventListener('pointermove', mover);
        elemento.removeEventListener('pointerleave', salir);
        elemento.removeEventListener('blur', salir);
        elemento.style.transition = '';
    };
}

export const vMagnetico: Directive<
    ElementoMagnetico,
    number | boolean | undefined
> = {
    mounted(elemento, binding) {
        if (binding.value === false) {
            return;
        }

        elemento.__limpiarMagnetico = aplicarMagnetismo(
            elemento,
            typeof binding.value === 'number' ? binding.value : 0.15,
        );
    },
    unmounted(elemento) {
        elemento.__limpiarMagnetico?.();
        delete elemento.__limpiarMagnetico;
    },
};

export default vMagnetico;
