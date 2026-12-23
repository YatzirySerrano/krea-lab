import type Lenis from 'lenis';
import { onBeforeUnmount, onMounted, readonly, ref, watch } from 'vue';
import type { Ref } from 'vue';
import {
    cargarGsap,
    esEscritorioPunteroFino,
    esNavegador,
    prefiereMovimientoReducido,
} from '@/composables/useGsap';
import type { MotorGsap } from '@/composables/useGsap';

/**
 * Movimiento global de la tienda pública: desplazamiento suave con Lenis
 * sincronizado con ScrollTrigger mediante el ticker de GSAP (un solo RAF).
 *
 * - Solo se inicia desde el layout público (`StoreLayout`) y se destruye al salir.
 * - Nunca en ERP, portal ni checkout (esos layouts no llaman a `useSiteMotion`).
 * - En táctil/móvil o con `prefers-reduced-motion` el desplazamiento es nativo.
 * - `bloquearDesplazamiento(clave)` detiene Lenis mientras haya un modal, drawer o
 *   menú abierto; `liberarDesplazamiento(clave)` lo reanuda cuando ya no queda ninguno.
 */

let lenis: Lenis | null = null;
let motor: MotorGsap | null = null;
let alTick: ((tiempo: number) => void) | null = null;
let usuarios = 0;
let generacion = 0;
const bloqueos = new Set<string>();
const activo = ref(false);

function aplicarBloqueos(): void {
    if (!lenis) {
        return;
    }

    if (bloqueos.size > 0) {
        lenis.stop();
    } else {
        lenis.start();
    }
}

async function iniciar(): Promise<void> {
    if (
        !esNavegador() ||
        lenis !== null ||
        prefiereMovimientoReducido() ||
        !esEscritorioPunteroFino()
    ) {
        return;
    }

    const miGeneracion = ++generacion;

    try {
        const [{ default: LenisClase }, cargado] = await Promise.all([
            import('lenis'),
            cargarGsap(),
        ]);

        // Se destruyó (o se volvió a iniciar) mientras se descargaba.
        if (miGeneracion !== generacion || usuarios === 0 || lenis !== null) {
            return;
        }

        motor = cargado;
        lenis = new LenisClase({
            lerp: 0.1,
            wheelMultiplier: 0.9,
            autoRaf: false,
            anchors: { offset: -desplazamientoEncabezado() },
            stopInertiaOnNavigate: true,
        });

        lenis.on('scroll', () => cargado.ScrollTrigger.update());

        alTick = (tiempo: number): void => {
            lenis?.raf(tiempo * 1000);
        };

        cargado.gsap.ticker.add(alTick);
        cargado.gsap.ticker.lagSmoothing(0);
        activo.value = true;
        aplicarBloqueos();
    } catch {
        // Sin Lenis el desplazamiento nativo sigue funcionando.
    }
}

function destruir(): void {
    generacion++;

    if (motor && alTick) {
        motor.gsap.ticker.remove(alTick);
        motor.gsap.ticker.lagSmoothing(500, 33);
    }

    lenis?.destroy();
    lenis = null;
    alTick = null;
    activo.value = false;
}

function desplazamientoEncabezado(): number {
    if (!esNavegador()) {
        return 0;
    }

    // Altura real del encabezado fijo (incluye la franja de anuncios de StoreLayout).
    const encabezado = document.querySelector<HTMLElement>(
        '[data-encabezado-publico]',
    );

    if (encabezado) {
        return encabezado.offsetHeight;
    }

    const valor = getComputedStyle(document.documentElement)
        .getPropertyValue('--altura-encabezado')
        .trim();
    const rem = parseFloat(
        getComputedStyle(document.documentElement).fontSize || '16',
    );

    if (valor.endsWith('rem')) {
        return parseFloat(valor) * rem;
    }

    return parseFloat(valor) || 0;
}

export type ObjetivoDesplazamiento = number | string | HTMLElement;

export type OpcionesDesplazamiento = {
    /** Píxeles a sumar al destino. Por omisión descuenta el encabezado fijo en elementos/selectores. */
    desplazamiento?: number;
    inmediato?: boolean;
    alTerminar?: () => void;
};

/**
 * Desplazamiento centralizado: usa Lenis si está activo; si no, scroll nativo
 * (instantáneo con movimiento reducido).
 */
export function desplazarA(
    objetivo: ObjetivoDesplazamiento,
    opciones: OpcionesDesplazamiento = {},
): void {
    if (!esNavegador()) {
        return;
    }

    const esNumero = typeof objetivo === 'number';
    const desplazamiento =
        opciones.desplazamiento ??
        (esNumero ? 0 : -desplazamientoEncabezado() - 16);
    const inmediato =
        opciones.inmediato === true || prefiereMovimientoReducido();

    if (lenis) {
        lenis.scrollTo(objetivo, {
            offset: desplazamiento,
            immediate: inmediato,
            force: true,
            onComplete: () => opciones.alTerminar?.(),
        });

        return;
    }

    let destino: number;

    if (esNumero) {
        destino = objetivo;
    } else {
        const elemento =
            typeof objetivo === 'string'
                ? document.querySelector<HTMLElement>(objetivo)
                : objetivo;

        if (!elemento) {
            return;
        }

        destino = elemento.getBoundingClientRect().top + window.scrollY;
    }

    window.scrollTo({
        top: Math.max(0, destino + desplazamiento),
        behavior: inmediato ? 'auto' : 'smooth',
    });

    if (opciones.alTerminar) {
        const terminar = opciones.alTerminar;

        if (inmediato || !('onscrollend' in window)) {
            terminar();
        } else {
            window.addEventListener('scrollend', () => terminar(), {
                once: true,
            });
        }
    }
}

/** Detiene el desplazamiento suave mientras `clave` (modal, drawer, menú) esté abierto. */
export function bloquearDesplazamiento(clave: string): void {
    bloqueos.add(clave);
    aplicarBloqueos();
}

export function liberarDesplazamiento(clave: string): void {
    bloqueos.delete(clave);
    aplicarBloqueos();
}

/** Recalcula dimensiones (tras navegar o cambiar el contenido). */
export function recalcularDesplazamiento(): void {
    lenis?.resize();
}

export type SiteMotion = {
    activo: Readonly<Ref<boolean>>;
    desplazarA: typeof desplazarA;
    bloquearDesplazamiento: typeof bloquearDesplazamiento;
    liberarDesplazamiento: typeof liberarDesplazamiento;
    recalcularDesplazamiento: typeof recalcularDesplazamiento;
};

/**
 * Inicia Lenis al montar el layout público y lo destruye al desmontarlo.
 * Llamar solo desde `StoreLayout` (u otro layout editorial explícito).
 *
 * @param habilitado Getter reactivo opcional; en `false` (p. ej. páginas de compra) Lenis se apaga.
 */
export function useSiteMotion(
    habilitado: () => boolean = () => true,
): SiteMotion {
    let montado = false;

    onMounted(() => {
        montado = true;
        usuarios++;

        if (habilitado()) {
            void iniciar();
        }
    });

    watch(habilitado, (permitido) => {
        if (!montado) {
            return;
        }

        if (permitido) {
            void iniciar();
        } else {
            destruir();
        }
    });

    onBeforeUnmount(() => {
        montado = false;
        usuarios = Math.max(0, usuarios - 1);

        if (usuarios === 0) {
            bloqueos.clear();
            destruir();
        }
    });

    return {
        activo: readonly(activo),
        desplazarA,
        bloquearDesplazamiento,
        liberarDesplazamiento,
        recalcularDesplazamiento,
    };
}
