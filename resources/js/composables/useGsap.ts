import type { gsap as GsapNucleo } from 'gsap';
import type { ScrollTrigger as ScrollTriggerClase } from 'gsap/ScrollTrigger';
import { nextTick, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import type { Ref, ShallowRef } from 'vue';

/**
 * Cargador único de GSAP + ScrollTrigger para la tienda pública.
 *
 * - Import dinámico: GSAP nunca entra al bundle inicial ni al ERP.
 * - Promesa compartida (singleton): el plugin se registra una sola vez.
 * - SSR seguro: nada toca `window` fuera de onMounted / del navegador.
 */
export type Gsap = typeof GsapNucleo;
export type ScrollTriggerEstatico = typeof ScrollTriggerClase;

export type MotorGsap = {
    gsap: Gsap;
    ScrollTrigger: ScrollTriggerEstatico;
};

let promesaMotor: Promise<MotorGsap> | null = null;
let motorCargado: MotorGsap | null = null;

export function esNavegador(): boolean {
    return typeof window !== 'undefined' && typeof document !== 'undefined';
}

export function cargarGsap(): Promise<MotorGsap> {
    if (!esNavegador()) {
        return Promise.reject(new Error('GSAP solo se carga en el navegador.'));
    }

    promesaMotor ??= Promise.all([import('gsap'), import('gsap/ScrollTrigger')])
        .then(([modulo, moduloScroll]) => {
            const gsap = modulo.gsap;
            const { ScrollTrigger } = moduloScroll;

            gsap.registerPlugin(ScrollTrigger);
            gsap.defaults({ ease: 'power3.out', duration: 0.9 });
            // Evita recalcular todo cuando la barra de direcciones móvil aparece o se oculta.
            ScrollTrigger.config({ ignoreMobileResize: true });

            motorCargado = { gsap, ScrollTrigger };

            return motorCargado;
        })
        .catch((error: unknown) => {
            promesaMotor = null;

            throw error;
        });

    return promesaMotor;
}

/** Motor ya cargado o null (no provoca la carga). */
export function motorGsapSiCargado(): MotorGsap | null {
    return motorCargado;
}

/** Recalcula posiciones de ScrollTrigger si GSAP ya está cargado. */
export function refrescarScrollTrigger(): void {
    motorCargado?.ScrollTrigger.refresh();
}

export function prefiereMovimientoReducido(): boolean {
    return (
        esNavegador() &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
}

/** Escritorio con puntero fino (ratón/trackpad): habilita magnetismo, Lenis y fijados. */
export function esEscritorioPunteroFino(): boolean {
    return (
        esNavegador() &&
        window.matchMedia(
            '(min-width: 1024px) and (hover: hover) and (pointer: fine)',
        ).matches
    );
}

export function esEscritorio(): boolean {
    return esNavegador() && window.matchMedia('(min-width: 1024px)').matches;
}

/** Lee un token de color de app.css (p. ej. `--marca-turquesa`) ya resuelto. */
export function leerToken(nombre: string, respaldo = ''): string {
    if (!esNavegador()) {
        return respaldo;
    }

    const valor = getComputedStyle(document.documentElement)
        .getPropertyValue(nombre)
        .trim();

    return valor === '' ? respaldo : valor;
}

export type ContextoAnimacion = MotorGsap & {
    raiz: HTMLElement;
    escritorio: boolean;
    punteroFino: boolean;
};

export type OpcionesUseGsap = {
    /** Por omisión no anima con `prefers-reduced-motion` (el contenido queda estático y visible). */
    respetarMovimientoReducido?: boolean;
    /** Refresca ScrollTrigger cuando cambia el tamaño del contenido (ResizeObserver con debounce). */
    refrescarAlRedimensionar?: boolean;
};

export type UseGsap = {
    listo: Ref<boolean>;
    motor: ShallowRef<MotorGsap | null>;
    refrescar: () => void;
    revertir: () => void;
};

/**
 * Crea animaciones acotadas al elemento del componente dentro de `gsap.context()`.
 * Al desmontar se revierte el contexto (tweens, timelines y ScrollTriggers creados dentro).
 *
 * @example
 * const raiz = ref<HTMLElement | null>(null);
 * useGsap(raiz, ({ gsap, raiz }) => {
 *     gsap.from(raiz.querySelectorAll('li'), { opacity: 0, stagger: 0.06, scrollTrigger: { trigger: raiz } });
 * });
 */
export function useGsap(
    raiz: Ref<HTMLElement | null | undefined>,
    configurar: (contexto: ContextoAnimacion) => void | (() => void),
    opciones: OpcionesUseGsap = {},
): UseGsap {
    const {
        respetarMovimientoReducido = true,
        refrescarAlRedimensionar = true,
    } = opciones;

    const listo = ref(false);
    const motor = shallowRef<MotorGsap | null>(null);

    let contexto: ReturnType<Gsap['context']> | null = null;
    let limpiezaUsuario: (() => void) | null = null;
    let observador: ResizeObserver | null = null;
    let temporizador: ReturnType<typeof setTimeout> | null = null;
    let desmontado = false;

    function refrescar(): void {
        motor.value?.ScrollTrigger.refresh();
    }

    function revertir(): void {
        if (temporizador !== null) {
            clearTimeout(temporizador);
            temporizador = null;
        }

        observador?.disconnect();
        observador = null;
        limpiezaUsuario?.();
        limpiezaUsuario = null;
        contexto?.revert();
        contexto = null;
        listo.value = false;
    }

    onMounted(() => {
        if (respetarMovimientoReducido && prefiereMovimientoReducido()) {
            return;
        }

        cargarGsap()
            .then(async (cargado) => {
                // Espera el render pendiente (p. ej. cambios de modo hechos en onMounted).
                await nextTick();

                const elemento = raiz.value;

                // Evita duplicados y animaciones de componentes ya desmontados.
                if (desmontado || contexto !== null || !elemento) {
                    return;
                }

                motor.value = cargado;
                contexto = cargado.gsap.context(() => {
                    const limpieza = configurar({
                        ...cargado,
                        raiz: elemento,
                        escritorio: esEscritorio(),
                        punteroFino: esEscritorioPunteroFino(),
                    });

                    limpiezaUsuario =
                        typeof limpieza === 'function' ? limpieza : null;
                }, elemento);

                listo.value = true;

                if (refrescarAlRedimensionar && 'ResizeObserver' in window) {
                    let primeraLectura = true;

                    observador = new ResizeObserver(() => {
                        if (primeraLectura) {
                            primeraLectura = false;

                            return;
                        }

                        if (temporizador !== null) {
                            clearTimeout(temporizador);
                        }

                        temporizador = setTimeout(() => {
                            cargado.ScrollTrigger.refresh();
                        }, 200);
                    });
                    observador.observe(elemento);
                }
            })
            .catch(() => {
                // Sin GSAP el contenido ya es visible y estático: no hay nada que recuperar.
            });
    });

    onBeforeUnmount(() => {
        desmontado = true;
        revertir();
    });

    return { listo, motor, refrescar, revertir };
}
