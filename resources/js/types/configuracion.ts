import type { OpcionSelector } from '@/types/admin';

export type SeccionConfiguracion = {
    clave: string;
    titulo: string;
    descripcion: string;
    href: string;
};

export type MagnitudUnidad =
    | 'masa'
    | 'longitud'
    | 'superficie'
    | 'volumen'
    | 'unidad'
    | 'tiempo';

export type UnidadMedidaFila = {
    id: number;
    nombre: string;
    clave: string;
    magnitud: MagnitudUnidad;
    magnitud_etiqueta: string;
    /** Decimal exacto en texto (6 decimales). */
    factor_base: string;
    decimales: number;
    activo: boolean;
    en_uso: boolean;
};

export type TipoImpuesto = 'traslado' | 'retencion';

export type ImpuestoFila = {
    id: number;
    nombre: string;
    clave: string;
    tipo: TipoImpuesto;
    /** Fracción decimal exacta en texto, p. ej. «0.160000». */
    tasa: string;
    /** Porcentaje en texto sin ceros sobrantes, p. ej. «16» u «8.5». */
    porcentaje: string;
    activo: boolean;
    en_uso: boolean;
};

export type CategoriaMaterialFila = {
    id: number;
    nombre: string;
    descripcion: string | null;
    activo: boolean;
    materiales: number;
};

export type SecuenciaFolioFila = {
    id: number;
    clave: string;
    nombre: string;
    prefijo: string;
    longitud: number;
    siguiente_numero: number;
    siguiente_folio: string;
};

export type EnlaceNotificacion = {
    href: string;
    etiqueta: string;
};

export type NotificacionFila = {
    id: string;
    tipo: string | null;
    titulo: string;
    mensaje: string | null;
    leida: boolean;
    fecha: string | null;
    enlace: EnlaceNotificacion | null;
};

export type OpcionMagnitud = OpcionSelector & { valor: MagnitudUnidad };
