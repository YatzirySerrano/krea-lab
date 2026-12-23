/**
 * Props de las páginas públicas de la tienda (catálogo, producto, páginas del CMS).
 *
 * Las secciones editoriales usan el contrato `./contenido`. Aquí solo hay datos de venta: nunca costos,
 * márgenes, existencias por almacén ni datos internos (el backend lo verifica con pruebas).
 */
import type {
    ColeccionResumen,
    Medio,
    MetaSeo,
    PaginaContenido,
    ProductoResumen,
} from './contenido';

export type Miga = { nombre: string; url: string };

/** Disponibilidad pública derivada de existencias (sin cantidades). */
export type Disponibilidad = 'en_existencia' | 'bajo_pedido' | 'agotado';

/** Tarjeta del listado del catálogo. */
export type ProductoTarjeta = ProductoResumen & {
    /** Hay variantes con precios distintos: el precio mostrado es «desde». */
    precioDesde: boolean;
    disponibilidad: Disponibilidad;
    categoria: string | null;
};

export type NodoCategoria = {
    id: number;
    nombre: string;
    slug: string;
    url: string;
    hijas: NodoCategoria[];
};

export type FacetaColeccion = {
    id: number;
    nombre: string;
    slug: string;
    url: string;
};

export type FacetaAtributo = {
    slug: string;
    nombre: string;
    tipo: 'seleccion' | 'color';
    valores: { slug: string; valor: string; colorHex: string | null }[];
};

export type OrdenCatalogo =
    | 'relevancia'
    | 'novedades'
    | 'precio_asc'
    | 'precio_desc';

export type FiltrosCatalogo = {
    q: string | null;
    categoria: string | null;
    coleccion: string | null;
    /** `{ slugAtributo: [slugValor, …] }` */
    atributos: Record<string, string[]>;
    disponibilidad: Exclude<Disponibilidad, 'agotado'> | null;
    /** Pesos enteros. */
    precio_min: number | null;
    precio_max: number | null;
    personalizable: boolean;
    orden: OrdenCatalogo;
};

export type EnlacePaginacionTienda = {
    url: string | null;
    label: string;
    active: boolean;
};

export type PaginadorTienda<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: EnlacePaginacionTienda[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type ContextoCatalogo = {
    tipo: 'catalogo' | 'categoria' | 'coleccion' | 'busqueda';
    titulo: string;
    descripcion: string | null;
    medio: Medio | null;
    /** URL base del listado (sin filtros). */
    url: string;
};

/** Props de `tienda/catalogo/Index` (catálogo, categoría, colección y búsqueda). */
export type PropsCatalogo = {
    contexto: ContextoCatalogo;
    productos: PaginadorTienda<ProductoTarjeta>;
    filtros: FiltrosCatalogo;
    facetas: {
        categorias: NodoCategoria[];
        colecciones: FacetaColeccion[];
        atributos: FacetaAtributo[];
    };
    migas: Miga[];
    seo: MetaSeo;
};

/** Props de `tienda/colecciones/Index`. */
export type PropsColecciones = {
    colecciones: ColeccionResumen[];
    migas: Miga[];
    seo: MetaSeo;
};

export type ElementoGaleria = {
    id: number;
    /** Imagen asociada a una variante concreta (null = general). */
    varianteId: number | null;
    medio: Medio;
    /** URL de reproductor (YouTube sin cookies / Vimeo) para videos externos. */
    incrustado: string | null;
};

export type AtributoProducto = {
    id: number;
    slug: string;
    nombre: string;
    tipo: 'seleccion' | 'color';
    valores: {
        id: number;
        valor: string;
        slug: string;
        colorHex: string | null;
    }[];
};

export type VarianteProductoPublica = {
    id: number;
    sku: string;
    nombre: string | null;
    precioCentavos: number | null;
    precioAnteriorCentavos: number | null;
    sujetoACotizacion: boolean;
    disponibilidad: Disponibilidad;
    esPredeterminada: boolean;
    /** IDs de `AtributoProducto.valores` que definen la variante. */
    valores: number[];
    /** Decimales como texto (milímetros y gramos). */
    dimensiones: {
        largoMm: string | null;
        anchoMm: string | null;
        altoMm: string | null;
        pesoGramos: string | null;
    };
};

export type OpcionPersonalizacionPublica = {
    id: number;
    etiqueta: string;
    tipo:
        | 'texto'
        | 'texto_largo'
        | 'seleccion'
        | 'color'
        | 'archivo'
        | 'numero';
    esObligatoria: boolean;
    maxCaracteres: number | null;
    /** Cargo al cliente por elegir la opción (precio de venta, no costo interno). */
    cargoAdicionalCentavos: number;
    diasAdicionales: number;
    instrucciones: string | null;
    valores: {
        id: number;
        valor: string;
        colorHex: string | null;
        cargoAdicionalCentavos: number;
    }[];
};

export type ProductoDetalle = {
    id: number;
    slug: string;
    nombre: string;
    url: string;
    /** SKU de la variante predeterminada. */
    sku: string | null;
    descripcionCorta: string | null;
    descripcion: string | null;
    instruccionesCuidado: string | null;
    condicionesEnvio: string | null;
    diasFabricacion: number | null;
    requiereAprobacionDiseno: boolean;
    personalizable: boolean;
    precioIncluyeImpuestos: boolean;
    disponibilidad: Disponibilidad;
    categoria: { nombre: string; url: string } | null;
    galeria: ElementoGaleria[];
    atributos: AtributoProducto[];
    variantes: VarianteProductoPublica[];
    opcionesPersonalizacion: OpcionPersonalizacionPublica[];
};

/** Props de `tienda/productos/Show`. */
export type PropsProducto = {
    producto: ProductoDetalle;
    relacionados: ProductoTarjeta[];
    /** Página publicada de contacto para «Solicitar cotización»; null si no existe. */
    cotizacionUrl: string | null;
    migas: Miga[];
    seo: MetaSeo;
};

/** Props de `tienda/Inicio`. */
export type PropsInicio = {
    pagina: PaginaContenido;
    vistaPrevia: boolean;
};

/** Props de `tienda/Pagina` (servicios, institucionales y legales). */
export type PropsPagina = {
    pagina: PaginaContenido;
    migas: Miga[];
    vistaPrevia: boolean;
};

/** Prop compartida `tienda` en las rutas públicas (middleware `CompartirDatosTienda`). */
export type DatosTienda = {
    anuncios: {
        id: number;
        texto: string;
        enlace: { texto: string; url: string } | null;
    }[];
    contacto: {
        whatsapp: string | null;
        direccion: string | null;
        mapa: string | null;
    };
    redes: { red: string; url: string }[];
    /**
     * Pie de página administrable: columnas de enlaces (páginas publicadas, catálogo, cuenta), datos de contacto y
     * horario si están configurados, y leyenda legal. Lo no configurado llega vacío o null (nunca inventado).
     */
    pie: {
        descripcion: string | null;
        columnas: {
            titulo: string;
            enlaces: { texto: string; url: string }[];
        }[];
        correo: string | null;
        telefono: string | null;
        horario: string | null;
        leyenda: string | null;
    };
};
