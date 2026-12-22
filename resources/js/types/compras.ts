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

export type ReferenciaFolio = {
    id: number;
    folio: string;
};

export type EstadoSolicitudCompra =
    | 'borrador'
    | 'enviada'
    | 'aprobada'
    | 'rechazada'
    | 'convertida';

export type SolicitudCompraFila = {
    id: number;
    folio: string;
    almacen: string;
    estado: EstadoSolicitudCompra;
    estado_etiqueta: string;
    fecha_requerida: string | null;
    solicitante: string | null;
    lineas: number;
    cotizaciones: number;
    creada: string | null;
};

export type SolicitudCompraResumen = {
    id: number;
    folio: string;
    estado: EstadoSolicitudCompra;
    estado_etiqueta: string;
    almacen: string;
    fecha_requerida: string | null;
    justificacion: string | null;
    motivo_rechazo: string | null;
    solicitante: string | null;
    creada: string | null;
    enviada: string | null;
    revisor: string | null;
    revisada: string | null;
};

export type LineaSolicitudCompraDetalle = {
    id: number;
    articulo_id: number;
    material_id: number | null;
    descripcion: string;
    sku: string | null;
    unidad: string | null;
    cantidad: string;
    notas: string | null;
};

/** Artículo tal como llega en los formularios de edición (sin existencias ni costos). */
export type ArticuloEnFormulario = {
    id: number;
    nombre: string;
    sku: string | null;
    unidad: string;
};

export type SolicitudCompraEdicion = {
    id: number;
    folio: string;
    almacen_id: string;
    fecha_requerida: string | null;
    justificacion: string | null;
    lineas: {
        articulo: ArticuloEnFormulario;
        cantidad: string;
        notas: string | null;
    }[];
};

export type EstadoCotizacionProveedor =
    | 'recibida'
    | 'seleccionada'
    | 'descartada'
    | 'convertida';

export type CotizacionDeSolicitud = {
    id: number;
    folio: string;
    proveedor: string;
    estado: EstadoCotizacionProveedor;
    estado_etiqueta: string;
    vigente_hasta: string | null;
    vigente: boolean;
    total_centavos: number | null;
};

export type CotizacionProveedorFila = {
    id: number;
    folio: string;
    proveedor: string;
    referencia_proveedor: string | null;
    solicitud: ReferenciaFolio | null;
    orden: ReferenciaFolio | null;
    estado: EstadoCotizacionProveedor;
    estado_etiqueta: string;
    fecha_cotizacion: string;
    vigente_hasta: string | null;
    vigente: boolean;
    total_centavos: number | null;
};

export type CotizacionProveedorEncabezado = {
    id: number;
    folio: string;
    estado: EstadoCotizacionProveedor;
    estado_etiqueta: string;
    proveedor_id: number;
    proveedor: string;
    referencia_proveedor: string | null;
    solicitud: ReferenciaFolio | null;
    orden: ReferenciaFolio | null;
    fecha_cotizacion: string;
    vigente_hasta: string | null;
    vigente: boolean;
    dias_entrega: number | null;
    subtotal_centavos: number | null;
    impuestos_centavos: number | null;
    total_centavos: number | null;
};

export type LineaCotizacionDetalle = {
    id: number;
    articulo_id: number;
    material_id: number | null;
    descripcion: string;
    sku: string | null;
    unidad: string | null;
    cantidad: string;
    costo_unitario: string | null;
    tasa_impuesto: string;
    subtotal_centavos: number | null;
    impuestos_centavos: number | null;
};

export type CotizacionProveedorEdicion = {
    id: number;
    folio: string;
    proveedor_id: string;
    referencia_proveedor: string | null;
    fecha_cotizacion: string;
    vigente_hasta: string | null;
    dias_entrega: number | null;
    condiciones: string | null;
    archivo_nombre: string | null;
    lineas: {
        articulo: ArticuloEnFormulario;
        linea_solicitud_compra_id: number | null;
        cantidad: string;
        costo_unitario: string;
        impuesto_id: number | null;
    }[];
};

export type SolicitudParaCotizar = {
    id: number;
    folio: string;
    lineas: {
        id: number;
        articulo: ArticuloEnFormulario;
        cantidad: string;
    }[];
};

export type ArticuloComparativo = {
    articulo_id: number;
    descripcion: string;
    sku: string | null;
    unidad: string | null;
    cantidad: string;
};

export type PrecioComparativo = {
    cantidad: string;
    costo_unitario: string;
    subtotal_centavos: number;
    es_mejor: boolean;
};

export type CotizacionComparativo = CotizacionProveedorEncabezado & {
    precios: Record<string, PrecioComparativo | null>;
    articulos_cubiertos: number;
    puede_seleccionar: boolean;
};
