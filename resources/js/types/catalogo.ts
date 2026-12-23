/**
 * Tipos del módulo de catálogo (ERP). Los importes llegan como centavos enteros
 * (`*_centavos`) o como texto en pesos con dos decimales (`precio`, `costo_*`).
 */

export type OpcionEnum = {
    valor: string;
    etiqueta: string;
};

export type OpcionCategoria = {
    id: number;
    nombre: string;
    ruta: string;
    profundidad: number;
};

export type OpcionSimple = {
    id: number;
    nombre: string;
};

export type ProductoFila = {
    id: number;
    nombre: string;
    sku: string | null;
    categoria: string | null;
    tipo: string;
    estado: string;
    estado_etiqueta: string;
    variantes: number;
    precio_desde_centavos: number | null;
    actualizado: string | null;
};

export type ProductoDetalle = {
    id: number;
    nombre: string;
    slug: string;
    tipo: string;
    estado: string;
    estado_etiqueta: string;
    categoria_producto_id: number | null;
    impuesto_id: number | null;
    precio_incluye_impuestos: boolean;
    descripcion_corta: string | null;
    descripcion: string | null;
    instrucciones_cuidado: string | null;
    condiciones_envio: string | null;
    dias_fabricacion: number | null;
    requiere_aprobacion_diseno: boolean;
    destacado: boolean;
    orden: number;
    seo_titulo: string | null;
    seo_descripcion: string | null;
    publicado_en: string | null;
    colecciones: number[];
    atributos: number[];
};

export type ValorAtributoResumen = {
    id: number;
    atributo_id?: number;
    valor: string;
    color_hex: string | null;
};

export type Variante = {
    id: number;
    sku: string;
    /** GTIN (EAN-8, UPC-A, EAN-13 o GTIN-14). */
    codigo_barras: string | null;
    nombre: string | null;
    precio: string | null;
    precio_centavos: number;
    precio_comparacion: string | null;
    /** Solo presente con el permiso `catalogo.productos.consultar_costos`. */
    costo_estimado?: string | null;
    peso_gramos: string | null;
    largo_mm: string | null;
    ancho_mm: string | null;
    alto_mm: string | null;
    es_predeterminada: boolean;
    activo: boolean;
    orden: number;
    controla_inventario: boolean;
    tiene_movimientos: boolean;
    valores: ValorAtributoResumen[];
};

export type RegistroHistorialPrecio = {
    id: number;
    fecha: string | null;
    sku: string | null;
    precio_anterior_centavos: number | null;
    precio_nuevo_centavos: number;
    costo_anterior_centavos?: number | null;
    costo_nuevo_centavos?: number | null;
    usuario: string | null;
};

export type ElementoMultimedia = {
    id: number;
    tipo: 'imagen' | 'video';
    url: string | null;
    es_externo: boolean;
    texto_alternativo: string | null;
    orden: number;
    es_principal: boolean;
};

export type ValorOpcionPersonalizacion = {
    id: number;
    valor: string;
    color_hex: string | null;
    costo_adicional: string | null;
};

export type OpcionPersonalizacion = {
    id: number;
    etiqueta: string;
    tipo: string;
    tipo_etiqueta: string;
    es_obligatoria: boolean;
    max_caracteres: number | null;
    costo_adicional: string | null;
    dias_adicionales: number;
    instrucciones: string | null;
    orden: number;
    activo: boolean;
    valores: ValorOpcionPersonalizacion[];
};

export type AtributoProducto = {
    id: number;
    nombre: string;
    tipo: string;
    valores: ValorAtributoResumen[];
};

export type PermisosProducto = {
    editar: boolean;
    publicar: boolean;
    precios: boolean;
    costos: boolean;
    duplicar: boolean;
};

export type CatalogosProducto = {
    tipos: OpcionEnum[];
    categorias: OpcionCategoria[];
    impuestos: OpcionSimple[];
    atributos: OpcionSimple[];
    colecciones: OpcionSimple[];
    tiposPersonalizacion: OpcionEnum[];
};

export type CategoriaNodo = {
    id: number;
    nombre: string;
    slug: string;
    ruta: string;
    profundidad: number;
    categoria_padre_id: number | null;
    descripcion: string | null;
    orden: number;
    visible: boolean;
    seo_titulo: string | null;
    seo_descripcion: string | null;
    imagen_url: string | null;
    subcategorias: number;
    productos: number;
};

export type ColeccionFila = {
    id: number;
    nombre: string;
    slug: string;
    visible: boolean;
    destacada: boolean;
    orden: number;
    productos: number;
};

export type ProductoColeccion = {
    id: number;
    nombre: string;
    estado: string;
};

export type ColeccionDetalle = {
    id: number;
    nombre: string;
    slug: string;
    descripcion: string | null;
    orden: number;
    visible: boolean;
    destacada: boolean;
    seo_titulo: string | null;
    seo_descripcion: string | null;
    imagen_url: string | null;
    productos: ProductoColeccion[];
};

export type ValorAtributoDetalle = {
    id: number;
    valor: string;
    slug: string;
    color_hex: string | null;
    orden: number;
    variantes: number;
};

export type AtributoDetalle = {
    id: number;
    nombre: string;
    slug: string;
    tipo: string;
    tipo_etiqueta: string;
    orden: number;
    productos: number;
    valores: ValorAtributoDetalle[];
};

export type ComponentePaquete = {
    variante_producto_id: number;
    sku: string | null;
    nombre: string;
    cantidad: string;
    activo: boolean;
    controla_inventario: boolean;
    existencia: string | null;
    paquetes_posibles: string | null;
};

export type DisponibilidadPaquete = {
    disponible: string | null;
    componentes: ComponentePaquete[];
};

export type VarianteElegible = {
    id: number;
    sku: string;
    nombre: string;
    controla_inventario: boolean;
};
