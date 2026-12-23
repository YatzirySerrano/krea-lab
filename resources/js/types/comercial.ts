/**
 * Tipos del módulo comercial. Importes en centavos enteros; cantidades como cadenas decimales.
 */

export type ResultadoBusqueda = {
    id: number;
    nombre: string;
    detalle: string | null;
};

export type VarianteBusqueda = ResultadoBusqueda & {
    precio_centavos: number;
    precio_incluye_impuestos: boolean;
};

export type PedidoFila = {
    id: number;
    folio: string;
    cliente: string;
    canal: string;
    estado: string;
    estado_etiqueta: string;
    estado_pago: string;
    estado_pago_etiqueta: string;
    estado_entrega_etiqueta: string;
    fecha: string | null;
    total_centavos: number;
};

export type LineaPedidoDetalle = {
    id: number;
    descripcion: string;
    sku: string | null;
    concepto: string;
    cantidad: string;
    cantidad_entregada: string;
    pendiente: string;
    precio_lista_centavos: number;
    descuento_centavos: number;
    subtotal_centavos: number;
    impuesto_centavos: number;
    total_centavos: number;
    personalizacion: Record<string, unknown> | null;
    /** La línea corresponde a un producto (puede tener orden de producción). */
    fabricable: boolean;
    ordenes_produccion: { id: number; folio: string; estado: string }[];
    costo_unitario_estimado_centavos?: number | null;
};

export type LineaVentaDetalle = {
    id: number;
    descripcion: string;
    sku: string | null;
    cantidad: string;
    precio_unitario_centavos: number;
    tasa_impuesto: string;
    descuento_centavos: number;
    subtotal_centavos: number;
    impuesto_centavos: number;
    total_centavos: number;
    costo_centavos?: number | null;
    margen?: string | null;
};

export type VentaDetalle = {
    id: number;
    folio: string;
    fecha: string | null;
    cliente: {
        id: number;
        nombre: string;
        rfc: string | null;
        razon_social: string | null;
        correo: string | null;
    } | null;
    pedido: { id: number; folio: string } | null;
    canal: string;
    importe_bruto_centavos: number;
    descuento_centavos: number;
    subtotal_centavos: number;
    impuesto_centavos: number;
    total_centavos: number;
};
