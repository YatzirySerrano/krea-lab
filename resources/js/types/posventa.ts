/** Tipos de posventa (devoluciones, garantías) y cotizaciones a clientes. Importes en centavos. */

export type EventoPosventa = {
    id: number;
    fecha: string | null;
    tipo: string;
    descripcion: string;
    estado_nuevo: string | null;
    usuario?: string | null;
    ip?: string | null;
};

export type EvidenciaPosventa = {
    id: number;
    nombre: string;
    tamano_bytes: number;
    fecha: string | null;
    url: string;
};

export type DevolucionFila = {
    id: number;
    folio: string;
    fecha: string | null;
    cliente: string;
    venta: string;
    estado: string;
    estado_etiqueta: string;
    motivo: string;
    origen: string;
    resolucion: string | null;
};

export type LineaDevolucionDetalle = {
    id: number;
    linea_venta_id: number;
    descripcion: string;
    sku: string | null;
    cantidad: string;
    cantidad_vendida: string;
    es_personalizado: boolean;
    cantidad_recibida: string | null;
    condicion: string | null;
    condicion_etiqueta: string | null;
    notas_inspeccion: string | null;
    total_linea_centavos: number;
};

export type DevolucionDetalle = DevolucionFila & {
    venta_id: number;
    cliente_id: number;
    descripcion: string;
    resolucion_solicitada: string | null;
    motivo_rechazo: string | null;
    motivo_cancelacion: string | null;
    fin_ventana: string | null;
    nota_credito: { id: number; folio: string; total_centavos: number } | null;
    reembolso: {
        id: number;
        monto_centavos: number;
        pago: string | null;
    } | null;
    notas_internas?: string | null;
    lineas: LineaDevolucionDetalle[];
};

export type LineaDevolvible = {
    id: number;
    descripcion: string;
    cantidad: string;
    disponible: string;
    es_personalizado: boolean;
    concepto?: string;
};

export type VentaDevolvible = {
    id: number;
    folio: string;
    fecha: string | null;
    cliente?: string | null;
    tiene_cliente?: boolean;
    fin_ventana: string | null;
    lineas: LineaDevolvible[];
};

export type GarantiaFila = {
    id: number;
    descripcion: string;
    cantidad: string;
    fuente: string;
    dias_vigencia: number;
    cobertura: string | null;
    inicia: string | null;
    vence: string | null;
    vigente: boolean;
    venta: string | null;
    reclamable?: boolean;
};

export type ReclamacionFila = {
    id: number;
    folio: string;
    fecha: string | null;
    cliente: string;
    producto: string;
    estado: string;
    estado_etiqueta: string;
    origen: string;
    resolucion: string | null;
};

export type ReclamacionDetalle = ReclamacionFila & {
    garantia: GarantiaFila;
    cantidad: string;
    descripcion_falla: string;
    diagnostico: string | null;
    detalle_resolucion: string | null;
    motivo_rechazo: string | null;
    motivo_cancelacion: string | null;
    venta_id: number;
    nota_credito: { id: number; folio: string; total_centavos: number } | null;
    costo_centavos?: number | null;
};

export type CotizacionFila = {
    id: number;
    folio: string;
    titulo: string;
    cliente: string;
    estado: string;
    estado_etiqueta: string;
    vigente_hasta: string;
    fecha: string | null;
    total_centavos: number;
};

export type LineaCotizacionDetalle = {
    id: number;
    descripcion: string;
    sku: string | null;
    concepto: string;
    cantidad: string;
    precio_unitario_centavos: number;
    descuento_centavos: number;
    subtotal_centavos: number;
    impuesto_centavos: number;
    total_centavos: number;
    personalizacion: string[];
    costo_centavos?: number | null;
    fuente_costo?: string | null;
    margen?: string | null;
};

export type CotizacionDetalle = CotizacionFila & {
    folio_base: string;
    version: number;
    descripcion: string | null;
    condiciones: string | null;
    cliente_datos: {
        id: number;
        nombre: string;
        correo: string | null;
        telefono: string | null;
        rfc: string | null;
        razon_social: string | null;
    };
    importe_bruto_centavos: number;
    descuento_centavos: number;
    subtotal_centavos: number;
    impuesto_centavos: number;
    enviada: string | null;
    respondida: string | null;
    motivo_rechazo: string | null;
    notas_internas?: string | null;
    correo_envio?: string | null;
    respuesta_ip?: string | null;
    motivo_cancelacion?: string | null;
    pedido?: { id: number; folio: string } | null;
    costo_estandar_centavos?: number | null;
    margen?: string | null;
    lineas: LineaCotizacionDetalle[];
};
