import type { TonoSemantico } from '@/types';
import type {
    EstadoActividad,
    EstadoEmpleado,
    EstadoSolicitudAusencia,
} from '@/types/personal';

/** Días ISO-8601 (1 = lunes … 7 = domingo). */
export const NOMBRES_DIAS: Record<number, string> = {
    1: 'Lunes',
    2: 'Martes',
    3: 'Miércoles',
    4: 'Jueves',
    5: 'Viernes',
    6: 'Sábado',
    7: 'Domingo',
};

export function tonoEstadoEmpleado(estado: EstadoEmpleado): TonoSemantico {
    return estado === 'activo' ? 'exito' : 'neutro';
}

export function tonoEstadoAusencia(
    estado: EstadoSolicitudAusencia,
): TonoSemantico {
    return {
        solicitada: 'advertencia',
        aprobada: 'exito',
        rechazada: 'peligro',
        cancelada: 'neutro',
    }[estado] as TonoSemantico;
}

export function tonoEstadoActividad(estado: EstadoActividad): TonoSemantico {
    return {
        pendiente: 'neutro',
        en_proceso: 'info',
        completada: 'exito',
        cancelada: 'neutro',
    }[estado] as TonoSemantico;
}

/** Minutos → «8 h 30 min». */
export function formatearMinutos(minutos: number | null): string {
    if (minutos === null) {
        return '—';
    }

    const horas = Math.floor(minutos / 60);
    const resto = minutos % 60;

    return horas > 0 ? `${horas} h ${resto} min` : `${resto} min`;
}

export function formatearBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

/** `Y-m-d` → `d/m/Y` sin pasar por Date (evita desfases de zona). */
export function fechaLegible(iso: string | null): string {
    if (iso === null || iso === '') {
        return '—';
    }

    const [anio, mes, dia] = iso.split('-');

    return `${dia}/${mes}/${anio}`;
}

export const claseSelect =
    'h-8 w-full rounded-md border border-input bg-transparent px-2.5 text-compacto shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60 dark:bg-input/30';
