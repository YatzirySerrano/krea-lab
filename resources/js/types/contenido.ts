/**
 * Contrato entre el CMS (backend: módulo Contenido) y los componentes editoriales de la tienda.
 *
 * El backend entrega exactamente estas formas; los componentes visuales las consumen sin
 * conocer tablas ni modelos. Ningún texto comercial vive en los componentes: todo llega aquí.
 * Cambiar este archivo es una decisión del agente líder (docs/ARCHITECTURE.md).
 */

/** Imagen o video administrado desde el ERP, ya optimizado. */
export type Medio = {
    tipo: 'imagen' | 'video';
    /** URL principal (imagen o video). */
    url: string;
    /** `srcset` listo para <img> (solo imágenes). */
    srcset: string | null;
    ancho: number | null;
    alto: number | null;
    /** Texto alternativo obligatorio para imágenes informativas; vacío solo si es decorativa. */
    alt: string;
    /** Póster para videos. */
    poster: string | null;
    /** Punto focal en porcentaje (0–100) para `object-position`. */
    focal: { x: number; y: number };
    /** Atribución/licencia visible cuando el recurso no es propio. */
    credito: string | null;
};

export type Enlace = { texto: string; url: string };

/** Efectos que el administrador puede activar o desactivar por sección (nunca código arbitrario). */
export type EfectosSeccion = {
    revelado: boolean;
    parallax: boolean;
    /** Solo en `hero`: escena tridimensional (si el dispositivo la soporta). */
    escena3d?: boolean;
    /** Solo en `manifiesto` y `proceso`: fijar la sección durante el desplazamiento en escritorio. */
    fijar?: boolean;
};

type SeccionBase<T extends string, D> = {
    id: number;
    tipo: T;
    /** Variante de presentación predefinida (lista cerrada por tipo). */
    variante: string;
    /** Ancla opcional para la navegación interna. */
    ancla: string | null;
    /** Superficie de color de la sección (tokens de marca). */
    superficie: 'marino' | 'crema' | 'blanco' | 'agua';
    efectos: EfectosSeccion;
    datos: D;
};

export type LineaNegocio = {
    id: number;
    slug: string;
    titulo: string;
    resumen: string;
    medio: Medio | null;
    /** Página propia de la línea (servicio) o destino en el catálogo. */
    url: string | null;
    /** false = «próximamente»: se muestra sin enlace. */
    disponible: boolean;
};

export type EscenaProceso = {
    id: number;
    palabra: string;
    frase: string;
    medio: Medio | null;
};

export type PreguntaFrecuente = {
    id: number;
    pregunta: string;
    /** Texto plano con saltos de línea; nunca HTML. */
    respuesta: string;
    categoria: string | null;
};

/** Tarjeta mínima de producto para secciones editoriales (el catálogo tiene su propio tipo). */
export type ProductoResumen = {
    id: number;
    slug: string;
    nombre: string;
    url: string;
    medio: Medio | null;
    /** Precio de venta vigente en centavos; null si el producto es «sujeto a cotización». */
    precioCentavos: number | null;
    precioAnteriorCentavos: number | null;
    sujetoACotizacion: boolean;
    personalizable: boolean;
};

export type ColeccionResumen = {
    id: number;
    slug: string;
    nombre: string;
    descripcion: string | null;
    url: string;
    medio: Medio | null;
};

export type SeccionHero = SeccionBase<
    'hero',
    {
        titular: string;
        subtitulo: string | null;
        eslogan: string | null;
        ctaPrimario: Enlace | null;
        ctaSecundario: Enlace | null;
        /** Respaldo estático cuando no hay WebGL o el movimiento está reducido. */
        medioRespaldo: Medio | null;
    }
>;

export type SeccionManifiesto = SeccionBase<
    'manifiesto',
    { texto: string; medio: Medio | null }
>;

export type SeccionIndiceLineas = SeccionBase<
    'indice_lineas',
    { titulo: string | null; lineas: LineaNegocio[] }
>;

export type SeccionMarquee = SeccionBase<
    'marquee',
    { lineaSolida: string; lineaContorno: string }
>;

export type SeccionProceso = SeccionBase<
    'proceso',
    { titulo: string | null; escenas: EscenaProceso[] }
>;

export type SeccionProductos = SeccionBase<
    'productos',
    {
        titulo: string;
        texto: string | null;
        enlace: Enlace | null;
        productos: ProductoResumen[];
    }
>;

export type SeccionColecciones = SeccionBase<
    'colecciones',
    { titulo: string; colecciones: ColeccionResumen[] }
>;

export type SeccionTextoMedio = SeccionBase<
    'texto_medio',
    {
        titulo: string;
        texto: string;
        medio: Medio | null;
        enlace: Enlace | null;
        /** Efecto de barrido láser sobre la imagen (solo si representa grabado). */
        barridoLaser: boolean;
    }
>;

export type SeccionCapas = SeccionBase<'capas', Record<string, never>>;

export type SeccionPreguntas = SeccionBase<
    'preguntas',
    { titulo: string; preguntas: PreguntaFrecuente[] }
>;

export type SeccionLlamado = SeccionBase<
    'llamado',
    {
        titulo: string;
        texto: string | null;
        ctaPrimario: Enlace | null;
        ctaSecundario: Enlace | null;
    }
>;

export type SeccionTextoLargo = SeccionBase<
    'texto_largo',
    {
        titulo: string | null;
        /** Markdown restringido convertido y sanitizado en el servidor. */
        html: string;
    }
>;

/** Fotografía editorial: composición asimétrica de 1 a 5 imágenes con pie opcional. */
export type SeccionGaleria = SeccionBase<
    'galeria',
    {
        titulo: string | null;
        texto: string | null;
        imagenes: { medio: Medio; pie: string | null }[];
        /** Barrido láser sobre la imagen principal (solo si representa grabado). */
        barridoLaser: boolean;
    }
>;

/** Personalización: cómo funciona pedir una pieza a medida. Pasos editables, sin plazos ni precios inventados. */
export type SeccionPersonalizacion = SeccionBase<
    'personalizacion',
    {
        titulo: string;
        texto: string | null;
        pasos: { titulo: string; texto: string }[];
        medio: Medio | null;
        ctaPrimario: Enlace | null;
        ctaSecundario: Enlace | null;
    }
>;

/**
 * Envíos: texto editable más los métodos de envío activos que el ERP tiene configurados (nunca valores fijos).
 * `costoCentavos`/`tiempo` llegan null si el método no los define o dependen de la dirección.
 */
export type SeccionEnvios = SeccionBase<
    'envios',
    {
        titulo: string;
        texto: string | null;
        metodos: {
            id: number;
            nombre: string;
            descripcion: string | null;
            tipo: 'paqueteria' | 'recoger_en_tienda' | 'entrega_local' | string;
            costoDesdeCentavos: number | null;
            tiempo: string | null;
        }[];
        enlace: Enlace | null;
    }
>;

export type SeccionContenido =
    | SeccionHero
    | SeccionManifiesto
    | SeccionIndiceLineas
    | SeccionMarquee
    | SeccionProceso
    | SeccionProductos
    | SeccionColecciones
    | SeccionTextoMedio
    | SeccionCapas
    | SeccionPreguntas
    | SeccionLlamado
    | SeccionTextoLargo
    | SeccionGaleria
    | SeccionPersonalizacion
    | SeccionEnvios;

export type TipoSeccion = SeccionContenido['tipo'];

export type MetaSeo = {
    titulo: string;
    descripcion: string | null;
    canonica: string;
    imagen: string | null;
    /** false en páginas privadas, borradores o pendientes de aprobación. */
    indexable: boolean;
    /** JSON-LD ya serializado por el servidor (Organization, Product, BreadcrumbList…). */
    datosEstructurados: string[];
};

/** Página administrable (inicio, servicios, institucionales y legales). */
export type PaginaContenido = {
    slug: string;
    titulo: string;
    /** Las páginas legales muestran un aviso mientras el propietario no las aprueba. */
    pendienteAprobacion: boolean;
    actualizadaEn: string | null;
    secciones: SeccionContenido[];
    seo: MetaSeo;
};
