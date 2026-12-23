/**
 * Tipos de los reportes del ERP y del tablero de inicio. Los importes llegan
 * en centavos enteros; las cantidades y porcentajes como cadenas decimales
 * exactas; las fechas ya formateadas en la zona comercial.
 */

export type TipoColumnaReporte =
    | 'texto'
    | 'entero'
    | 'cantidad'
    | 'centavos'
    | 'porcentaje'
    | 'fecha'
    | 'fecha_hora';

export type ColumnaReporte = {
    clave: string;
    titulo: string;
    tipo: TipoColumnaReporte;
    totalizable: boolean;
};

export type FiltroReporte = {
    clave: string;
    etiqueta: string;
    tipo: 'rango' | 'seleccion' | 'texto';
    opciones: { valor: string; etiqueta: string }[];
};

export type ValorCelda = string | number | null;

export type FilaReporte = Record<string, ValorCelda>;

export type DefinicionReporte = {
    clave: string;
    titulo: string;
    descripcion: string;
    grupo: string;
    leyenda: string | null;
    notas: string[];
};

export type PropsEncabezadoReporte = {
    reporte: DefinicionReporte;
    filtrosDisponibles: FiltroReporte[];
    filtros: Record<string, string>;
    descripcionFiltros: { etiqueta: string; valor: string }[];
    columnas: ColumnaReporte[];
    columnasOmitidas: string[];
};

export type Comparacion = {
    actual: number;
    anterior: number;
    diferencia: number;
    variacion_porcentaje: string | null;
};

export type TableroVentas = {
    ventas_netas: Comparacion;
    cobros: Comparacion;
    utilidad_bruta?: Comparacion;
    margen_bruto_porcentaje?: string | null;
};

export type TableroFinanzas = {
    cuentas_por_cobrar: number;
    cuentas_por_cobrar_vencidas: number;
    cuentas_por_pagar: number;
    cuentas_por_pagar_vencidas: number;
    anticipos: number;
    flujo_neto: Comparacion;
};

export type TableroInventario = {
    bajo_minimo: number | null;
    valor_centavos: number | null;
};

export type TableroOperacion = {
    pedidos?: {
        por_entregar: number;
        del_periodo: { estado: string; etiqueta: string; total: number }[];
    };
    produccion?: {
        en_cola: number;
        en_proceso: number;
        pausadas: number;
        control_calidad: number;
    };
    maquinas?: { en_mantenimiento: number; fuera_de_servicio: number };
    devoluciones_abiertas?: number;
    reclamaciones_abiertas?: number;
    sesiones_caja_abiertas?: number;
};
