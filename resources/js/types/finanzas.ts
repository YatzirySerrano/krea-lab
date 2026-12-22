/**
 * Tipos del módulo de finanzas. Todos los importes son centavos enteros
 * (`*_centavos`); nunca se calculan importes con flotantes en el cliente.
 */

export type PagoFila = {
    id: number;
    folio: string;
    fecha: string | null;
    tipo: string;
    tipo_etiqueta: string;
    direccion: 'entrada' | 'salida';
    metodo_etiqueta: string;
    cuenta: string;
    monto_centavos: number;
    saldo_no_aplicado_centavos: number;
    estado: string;
    estado_etiqueta: string;
    es_reversa: boolean;
    referencia: string | null;
};

export type DocumentoFila = {
    id: number;
    folio: string;
    naturaleza: 'por_cobrar' | 'por_pagar' | 'prestamo';
    concepto: string;
    contraparte: string | null;
    categoria: string;
    fecha: string;
    vencimiento: string | null;
    total_centavos: number;
    saldo_centavos: number;
    estado: string;
    estado_etiqueta: string;
    es_reversa: boolean;
};

export type OpcionCuenta = { valor: string; etiqueta: string };

export type Antiguedad = {
    corriente: number;
    d1_30: number;
    d31_60: number;
    d61_90: number;
    mas_90: number;
    total: number;
};

export type RangoDias = { desde: string; hasta: string };

export type Emisor = Partial<
    Record<
        | 'nombre_comercial'
        | 'razon_social'
        | 'rfc'
        | 'domicilio_fiscal'
        | 'telefono'
        | 'correo_contacto',
        string | null
    >
>;
