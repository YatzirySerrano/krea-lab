import type { TonoSemantico } from '@/types';
import type {
    EstadoAlertaMantenimiento,
    EstadoMantenimiento,
    EstadoMaquina,
} from '@/types/maquinaria';

/**
 * Presentación compartida por las pantallas de maquinaria y producción: tonos de estado,
 * clases de controles nativos y formato de horas, porcentajes y tamaños. Solo lectura;
 * los valores exactos siempre los calcula el servidor.
 */

const tonosMaquina: Record<EstadoMaquina, TonoSemantico> = {
    operativa: 'exito',
    en_mantenimiento: 'advertencia',
    fuera_de_servicio: 'peligro',
    baja: 'neutro',
};

const tonosMantenimiento: Record<EstadoMantenimiento, TonoSemantico> = {
    programado: 'info',
    en_proceso: 'advertencia',
    completado: 'exito',
    cancelado: 'neutro',
};

const tonosAlerta: Record<EstadoAlertaMantenimiento, TonoSemantico> = {
    abierta: 'advertencia',
    atendida: 'exito',
    descartada: 'neutro',
};

export function tonoEstadoMaquina(estado: EstadoMaquina): TonoSemantico {
    return tonosMaquina[estado];
}

export function tonoEstadoMantenimiento(
    estado: EstadoMantenimiento,
): TonoSemantico {
    return tonosMantenimiento[estado];
}

export function tonoEstadoAlerta(
    estado: EstadoAlertaMantenimiento,
): TonoSemantico {
    return tonosAlerta[estado];
}

export const claseSelect =
    'h-8 w-full rounded-md border border-input bg-transparent px-2.5 text-compacto shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60 aria-invalid:border-destructive dark:bg-input/30';

export const claseInput = 'h-8 md:text-compacto';

export const claseSeccion = 'rounded-md border bg-surface';

export const claseEncabezadoSeccion =
    'flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5';

const formatoDecimal = new Intl.NumberFormat('es-MX', {
    maximumFractionDigits: 2,
});

const formatoPorcentaje = new Intl.NumberFormat('es-MX', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

export function formatearHoras(horas: string | null | undefined): string {
    if (horas === null || horas === undefined || horas === '') {
        return '—';
    }

    return `${formatoDecimal.format(Number(horas))} h`;
}

export function formatearMinutos(minutos: string | null | undefined): string {
    if (minutos === null || minutos === undefined || minutos === '') {
        return '—';
    }

    return `${formatoDecimal.format(Number(minutos))} min`;
}

/**
 * Porcentaje en escala 100 (cadena decimal del servidor) con 2 decimales.
 */
export function formatearPorcentaje(valor: string | null | undefined): string {
    if (valor === null || valor === undefined || valor === '') {
        return '—';
    }

    return `${formatoPorcentaje.format(Number(valor))} %`;
}

export function formatearTamano(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${formatoDecimal.format(bytes / 1024)} KB`;
    }

    return `${formatoDecimal.format(bytes / (1024 * 1024))} MB`;
}

/**
 * Hora local actual en formato `YYYY-MM-DDTHH:mm` para campos datetime-local.
 */
export function ahoraLocal(desplazamientoMinutos = 0): string {
    const fecha = new Date(Date.now() + desplazamientoMinutos * 60_000);
    const dosDigitos = (valor: number): string =>
        String(valor).padStart(2, '0');

    return `${fecha.getFullYear()}-${dosDigitos(fecha.getMonth() + 1)}-${dosDigitos(fecha.getDate())}T${dosDigitos(fecha.getHours())}:${dosDigitos(fecha.getMinutes())}`;
}
