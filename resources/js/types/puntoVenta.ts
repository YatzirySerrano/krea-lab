import type { ResultadoBusqueda } from '@/types/comercial';

export type VarianteMostrador = ResultadoBusqueda & {
    sku: string;
    codigo_barras: string | null;
    exacta: boolean;
    precio_centavos: number;
    existencia: string | null;
};

export type LineaCarrito = {
    clave: string;
    variante_producto_id: number;
    nombre: string;
    sku: string;
    precio_centavos: number;
    existencia: string | null;
    cantidad: string;
    descuento: string;
};

export type LineaCotizada = {
    indice: number;
    descripcion: string;
    sku: string | null;
    cantidad: string;
    precio_lista_centavos: number;
    descuento_centavos: number;
    total_centavos: number;
};

export type Cotizacion = {
    lineas: LineaCotizada[];
    subtotal_centavos: number;
    impuesto_centavos: number;
    total_centavos: number;
    descuento_promociones_centavos: number;
    promociones: {
        nombre: string;
        cupon: string | null;
        descuento_centavos: number;
    }[];
    avisos: string[];
};

export type SesionMostrador = {
    id: number;
    folio: string;
    abierta_en: string | null;
    caja: {
        id: number;
        nombre: string;
        tarjeta: boolean;
        transferencia: boolean;
    };
};

export type TicketReciente = {
    id: number;
    folio: string;
    hora: string | null;
    total_centavos: number;
    estado: string;
    estado_etiqueta: string;
};

export type TicketDetalle = {
    id: number;
    folio: string;
    fecha: string | null;
    estado: string;
    estado_etiqueta: string;
    motivo_cancelacion: string | null;
    caja: string;
    sesion: string;
    sesion_id: number;
    cajero: string;
    cliente: string;
    importe_bruto_centavos: number;
    descuento_centavos: number;
    subtotal_centavos: number;
    impuesto_centavos: number;
    total_centavos: number;
};

export type LineaTicket = {
    id: number;
    descripcion: string;
    sku: string | null;
    cantidad: string;
    descuento_centavos: number;
    total_centavos: number;
};

export type PagoTicket = {
    id: number;
    tipo: string;
    es_reembolso: boolean;
    metodo: string;
    monto_centavos: number;
    recibido_centavos: number | null;
    cambio_centavos: number;
    referencia: string | null;
};

export type SesionFila = {
    id: number;
    folio: string;
    caja: string;
    cajero: string;
    abierta_en: string | null;
    cerrada_en: string | null;
    estado: string;
    estado_etiqueta: string;
    diferencia_centavos: number | null;
};

export type FilaArqueo = {
    denominacion_centavos: number;
    cantidad: string;
};
