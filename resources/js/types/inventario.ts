/**
 * Tipos de las pantallas de inventario. Cantidades y costos llegan como cadenas decimales exactas:
 * cantidades con 4 decimales y costos unitarios en centavos por unidad con 6 decimales.
 * Los importes (`*_centavos`) son enteros.
 */

import type { OpcionSelector } from '@/types';

export type OpcionSelectorAlmacen = {
    valor: string;
    etiqueta: string;
    es_predeterminado: boolean;
};

export type ArticuloResumen = {
    id: number;
    nombre: string;
    sku: string | null;
    tipo: string;
    unidad: string;
    existencia: string;
    costo_promedio: string | null;
    costo_referencia: string | null;
    controla_lotes: boolean;
};

export type AlmacenFila = {
    id: number;
    nombre: string;
    clave: string;
    direccion: string | null;
    es_predeterminado: boolean;
    activo: boolean;
    articulos_con_existencia: number;
    ubicaciones: number;
};

export type MaterialFila = {
    id: number;
    nombre: string;
    sku: string;
    marca: string | null;
    categoria: string | null;
    unidad: string | null;
    existencia: string;
    stock_minimo: string | null;
    bajo_minimo: boolean;
    activo: boolean;
    costo_promedio: string | null;
};

export type MaterialEdicion = {
    id: number;
    nombre: string;
    sku: string;
    categoria_material_id: number | null;
    marca: string | null;
    color: string | null;
    descripcion: string | null;
    unidad_medida_id: number;
    stock_minimo: string | null;
    stock_maximo: string | null;
    permite_negativo: boolean;
    controla_lotes: boolean;
    activo: boolean;
    tiene_movimientos: boolean;
};

export type MaterialDetalle = {
    id: number;
    nombre: string;
    sku: string;
    marca: string | null;
    color: string | null;
    descripcion: string | null;
    categoria: string | null;
    articulo_inventario_id: number;
    unidad: string;
    unidad_clave: string;
    stock_minimo: string | null;
    stock_maximo: string | null;
    permite_negativo: boolean;
    controla_lotes: boolean;
    activo: boolean;
    existencia_total: string;
    bajo_minimo: boolean;
    costo_promedio: string | null;
    valor_total_centavos: number | null;
};

export type ExistenciaAlmacen = {
    almacen_id: number;
    almacen: string;
    almacen_activo: boolean;
    ubicacion: string | null;
    lote: string | null;
    caducidad: string | null;
    cantidad: string;
    reservada: string;
    valor_centavos: number | null;
};

export type MovimientoKardex = {
    id: number;
    fecha: string | null;
    tipo: string;
    tipo_etiqueta: string;
    almacen: string;
    ubicacion: string | null;
    lote: string | null;
    cantidad: string;
    saldo_almacen: string;
    saldo_total: string;
    motivo: string | null;
    usuario: string | null;
    costo_unitario: string | null;
    costo_total_centavos: number | null;
    costo_promedio_resultante: string | null;
};

export type ProveedorDeArticulo = {
    id: number;
    nombre: string;
    sku_proveedor: string | null;
    costo_referencia: string | null;
    dias_entrega: number | null;
    es_preferido: boolean;
};

export type CostoHistorico = {
    id: number;
    fecha: string | null;
    orden_id: number;
    orden_folio: string;
    recepcion_id: number;
    recepcion_folio: string;
    proveedor_id: number;
    proveedor: string;
    cantidad: string;
    costo_unitario: string;
};

export type ExistenciaFila = {
    id: number;
    material_id: number | null;
    nombre: string;
    sku: string | null;
    tipo: string;
    unidad: string;
    activo: boolean;
    por_almacen: Record<string, string>;
    existencia: string;
    reservada: string;
    stock_minimo: string | null;
    bajo_minimo: boolean;
    costo_promedio: string | null;
    valor_centavos: number | null;
};

export type AlmacenColumna = {
    id: number;
    nombre: string;
    clave: string;
};

export type MovimientoFila = {
    id: number;
    fecha: string | null;
    tipo: string;
    tipo_etiqueta: string;
    es_entrada: boolean;
    articulo_id: number;
    material_id: number | null;
    articulo: string;
    sku: string | null;
    unidad: string | null;
    almacen: string;
    cantidad: string;
    saldo: string;
    motivo: string | null;
    usuario: string | null;
    recepcion: { id: number; folio: string } | null;
    costo_unitario: string | null;
    costo_total_centavos: number | null;
};

export type TipoAjuste = {
    valor: string;
    etiqueta: string;
    es_entrada: boolean;
    requiere_costo: boolean;
};

/** Ubicaciones activas por almacén (clave = id del almacén). Llega como `[]` si no hay ninguna. */
export type UbicacionesPorAlmacen = Record<string, OpcionSelector[]> | [];

export type UbicacionFila = {
    id: number;
    codigo: string;
    nombre: string;
    tipo: string;
    tipo_etiqueta: string;
    activo: boolean;
    articulos_con_existencia: number;
};

export type LoteFila = {
    id: number;
    codigo: string;
    articulo_id: number;
    material_id: number | null;
    articulo: string;
    sku: string | null;
    unidad: string | null;
    fecha_fabricacion: string | null;
    fecha_caducidad: string | null;
    vencido: boolean;
    notas: string | null;
    existencia: string;
};

export type LoteDeArticulo = {
    id: number;
    codigo: string;
    fecha_fabricacion: string | null;
    fecha_caducidad: string | null;
    notas: string | null;
    existencia: string;
};

/** Existencia de un artículo por almacén, ubicación y lote (endpoint JSON `articulos.existencias`). */
export type ExistenciaDetallada = {
    almacen_id: number;
    almacen: string;
    ubicacion_almacen_id: number | null;
    ubicacion: string | null;
    lote_inventario_id: number | null;
    lote: string | null;
    caducidad: string | null;
    cantidad: string;
};

export type ConteoFila = {
    id: number;
    folio: string;
    almacen: string;
    ubicacion: string | null;
    estado: string;
    estado_etiqueta: string;
    lineas: number;
    lineas_contadas: number;
    creador: string | null;
    creado: string | null;
    cerrado: string | null;
};

export type ConteoDetalle = {
    id: number;
    folio: string;
    almacen: string;
    ubicacion: string | null;
    estado: string;
    estado_etiqueta: string;
    notas: string | null;
    motivo_cancelacion: string | null;
    creador: string | null;
    creado: string | null;
    iniciador: string | null;
    iniciado: string | null;
    cerrador: string | null;
    cerrado: string | null;
};

export type LineaConteo = {
    id: number;
    articulo_id: number;
    material_id: number | null;
    articulo: string;
    sku: string | null;
    unidad: string | null;
    ubicacion: string | null;
    lote: string | null;
    caducidad: string | null;
    cantidad_teorica: string | null;
    cantidad_contada: string | null;
    diferencia: string | null;
    notas: string | null;
    movimiento_id: number | null;
    valor_diferencia_centavos: number | null;
};
