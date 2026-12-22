/**
 * Tipos de las pantallas de compras. Costos unitarios en centavos por unidad (cadena, 6 decimales);
 * importes en centavos enteros.
 */

export type ProveedorFila = {
    id: number;
    nombre_comercial: string;
    razon_social: string | null;
    rfc: string | null;
    correo: string | null;
    telefono: string | null;
    contacto_principal: string | null;
    articulos: number;
    ordenes: number;
    activo: boolean;
};

export type ProveedorDatos = {
    id: number;
    nombre_comercial: string;
    razon_social: string | null;
    rfc: string | null;
    correo: string | null;
    telefono: string | null;
    sitio_web: string | null;
    direccion: string | null;
    condiciones_comerciales: string | null;
    dias_credito: number | null;
    notas: string | null;
    activo: boolean;
};

export type ContactoProveedor = {
    id: number;
    nombre: string;
    puesto: string | null;
    correo: string | null;
    telefono: string | null;
    es_principal: boolean;
};

export type ArticuloDeProveedor = {
    id: number;
    material_id: number | null;
    nombre: string;
    sku: string | null;
    unidad: string;
    sku_proveedor: string | null;
    costo_referencia: string | null;
    dias_entrega: number | null;
    es_preferido: boolean;
};

export type HistorialCostoProveedor = {
    id: number;
    fecha: string | null;
    orden_id: number;
    orden_folio: string;
    recepcion_id: number;
    recepcion_folio: string;
    articulo_id: number;
    descripcion: string;
    cantidad: string;
    costo_unitario: string | null;
};

export type EstadoOrdenCompra =
    | 'borrador'
    | 'enviada'
    | 'recibida_parcial'
    | 'recibida'
    | 'cancelada';

export type OrdenCompraFila = {
    id: number;
    folio: string;
    proveedor: string;
    almacen: string;
    estado: EstadoOrdenCompra;
    estado_etiqueta: string;
    fecha_emision: string;
    fecha_esperada: string | null;
    total_centavos: number | null;
};

export type OrdenCompraResumen = {
    id: number;
    folio: string;
    estado: EstadoOrdenCompra;
    estado_etiqueta: string;
    proveedor_id: number;
    proveedor: string;
    almacen_id: number;
    almacen: string;
    fecha_emision: string;
    fecha_esperada: string | null;
    notas: string | null;
    motivo_cancelacion: string | null;
    subtotal_centavos: number | null;
    impuestos_centavos: number | null;
    total_centavos: number | null;
};

export type LineaOrdenCompraDetalle = {
    id: number;
    articulo_id: number;
    material_id: number | null;
    descripcion: string;
    sku: string | null;
    unidad: string | null;
    cantidad: string;
    cantidad_recibida: string;
    pendiente: string;
    costo_unitario: string | null;
    tasa_impuesto: string;
    subtotal_centavos: number | null;
    impuestos_centavos: number | null;
};

export type RecepcionResumen = {
    id: number;
    folio: string;
    fecha: string;
    almacen: string;
    receptor: string | null;
    lineas: number;
};

export type OpcionImpuesto = {
    valor: string;
    etiqueta: string;
    tasa: string;
};

export type LineaRecepcionPendiente = {
    id: number;
    descripcion: string;
    sku: string | null;
    unidad: string | null;
    cantidad: string;
    cantidad_recibida: string;
    pendiente: string;
    costo_unitario: string | null;
};

export type RecepcionFila = {
    id: number;
    folio: string;
    fecha: string;
    orden_id: number;
    orden_folio: string;
    proveedor: string;
    almacen: string;
    receptor: string | null;
    lineas: number;
};
