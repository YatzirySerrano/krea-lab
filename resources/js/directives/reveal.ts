import type { Directive, DirectiveBinding } from 'vue';

/**
 * v-reveal — revelado al entrar al viewport con UN IntersectionObserver compartido.
 *
 * Uso:
 *   <div v-reveal>…</div>                         (variante `up`)
 *   <img v-reveal:image="{ retraso: 120 }" />
 *   <p v-reveal:fade="80" />                      (número = retraso en ms)
 *   <section v-reveal:up="false" />               (desactivado: visible sin efecto)
 *
 * Variantes: up | fade | left | right | scale | clip | image (`titulo` es interna de TituloRevelado).
 * Se revela una sola vez y deja de observar. Los estilos viven en app.css y solo
 * ocultan cuando <html> tiene la clase `js`; con `prefers-reduced-motion` todo es visible.
 */
export type VarianteReveal =
    | 'up'
    | 'fade'
    | 'left'
    | 'right'
    | 'scale'
    | 'clip'
    | 'image'
    | 'titulo';

export type OpcionesReveal =
    | {
          /** Retraso en ms antes de animar. */
          retraso?: number;
          /** Intervalo entre palabras (solo `titulo`), en ms. */
          escalon?: number;
      }
    | number
    | boolean
    | undefined;

const VARIANTES: ReadonlySet<string> = new Set<VarianteReveal>([
    'up',
    'fade',
    'left',
    'right',
    'scale',
    'clip',
    'image',
    'titulo',
]);

let observador: IntersectionObserver | null = null;

function revelar(elemento: HTMLElement): void {
    elemento.setAttribute('data-revelado', '');
    observador?.unobserve(elemento);
}

function obtenerObservador(): IntersectionObserver | null {
    if (typeof window === 'undefined' || !('IntersectionObserver' in window)) {
        return null;
    }

    observador ??= new IntersectionObserver(
        (entradas) => {
            for (const entrada of entradas) {
                if (entrada.isIntersecting) {
                    revelar(entrada.target as HTMLElement);
                }
            }
        },
        { rootMargin: '0px 0px -8% 0px', threshold: 0 },
    );

    return observador;
}

function movimientoReducido(): boolean {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function aplicar(
    elemento: HTMLElement,
    binding: DirectiveBinding<OpcionesReveal, string, string>,
): void {
    if (binding.value === false) {
        elemento.removeAttribute('data-reveal');

        return;
    }

    const variante =
        binding.arg && VARIANTES.has(binding.arg) ? binding.arg : 'up';
    const opciones =
        typeof binding.value === 'object' && binding.value !== null
            ? binding.value
            : {};
    const retraso =
        typeof binding.value === 'number'
            ? binding.value
            : (opciones.retraso ?? 0);

    elemento.setAttribute('data-reveal', variante);

    if (retraso > 0) {
        elemento.style.setProperty('--reveal-retraso', `${retraso}ms`);
    }

    if (opciones.escalon !== undefined) {
        elemento.style.setProperty('--escalon', `${opciones.escalon}ms`);
    }

    const io = obtenerObservador();

    if (!io || movimientoReducido()) {
        revelar(elemento);

        return;
    }

    io.observe(elemento);
}

export const vReveal: Directive<HTMLElement, OpcionesReveal, string, string> = {
    mounted(elemento, binding) {
        aplicar(elemento, binding);
    },
    unmounted(elemento) {
        observador?.unobserve(elemento);
    },
};

export default vReveal;
