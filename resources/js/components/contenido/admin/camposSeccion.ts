/**
 * Campos de `datos` por tipo de sección. Debe coincidir exactamente con
 * `App\Services\Contenido\Secciones\EsquemaSecciones::campos()` (el servidor rechaza claves extra).
 */
export type ClaseCampo =
    | 'texto'
    | 'parrafo'
    | 'markdown'
    | 'enlace'
    | 'medio'
    | 'imagen'
    | 'coleccion'
    | 'categoria'
    | 'productos'
    | 'colecciones'
    | 'fuente'
    | 'entero'
    | 'booleano'
    | 'imagenes'
    | 'pasos';

/** Elemento editable de una lista (`imagenes`: a = id del medio, b = pie; `pasos`: a = título, b = texto). */
export type ElementoLista = { a: string; b: string };

export type CampoSeccion = {
    clave: string;
    clase: ClaseCampo;
    etiqueta: string;
    maximo?: number;
    /** Solo `imagenes` y `pasos`: cantidad máxima de elementos. */
    maximoElementos?: number;
    requerido?: boolean;
    ayuda?: string;
    /** Solo se muestra cuando `datos.fuente` tiene este valor. */
    siFuente?: string;
};

const titulo = (requerido: boolean): CampoSeccion => ({
    clave: 'titulo',
    clase: 'texto',
    etiqueta: 'Título',
    maximo: 160,
    requerido,
});

export const CAMPOS_SECCION: Record<string, CampoSeccion[]> = {
    hero: [
        {
            clave: 'titular',
            clase: 'texto',
            etiqueta: 'Titular',
            maximo: 160,
            requerido: true,
        },
        {
            clave: 'subtitulo',
            clase: 'parrafo',
            etiqueta: 'Subtítulo',
            maximo: 300,
        },
        { clave: 'eslogan', clase: 'texto', etiqueta: 'Eslogan', maximo: 160 },
        {
            clave: 'cta_primario',
            clase: 'enlace',
            etiqueta: 'Botón principal',
        },
        {
            clave: 'cta_secundario',
            clase: 'enlace',
            etiqueta: 'Botón secundario',
        },
        {
            clave: 'medio_respaldo_id',
            clase: 'imagen',
            etiqueta: 'Imagen de respaldo',
            ayuda: 'Se muestra si el dispositivo no admite la escena 3D o prefiere movimiento reducido.',
        },
    ],
    manifiesto: [
        {
            clave: 'texto',
            clase: 'parrafo',
            etiqueta: 'Texto',
            maximo: 1500,
            requerido: true,
        },
        { clave: 'medio_id', clase: 'medio', etiqueta: 'Imagen o video' },
    ],
    indice_lineas: [
        {
            ...titulo(false),
            ayuda: 'Muestra las líneas de negocio publicadas, visibles y disponibles.',
        },
    ],
    marquee: [
        {
            clave: 'linea_solida',
            clase: 'texto',
            etiqueta: 'Línea sólida',
            maximo: 120,
            requerido: true,
        },
        {
            clave: 'linea_contorno',
            clase: 'texto',
            etiqueta: 'Línea de contorno',
            maximo: 120,
            requerido: true,
        },
    ],
    proceso: [
        {
            ...titulo(false),
            ayuda: 'Muestra las escenas del proceso visibles, en su orden.',
        },
    ],
    productos: [
        titulo(true),
        { clave: 'texto', clase: 'parrafo', etiqueta: 'Texto', maximo: 600 },
        { clave: 'enlace', clase: 'enlace', etiqueta: 'Enlace' },
        { clave: 'fuente', clase: 'fuente', etiqueta: 'Origen de productos' },
        {
            clave: 'coleccion_id',
            clase: 'coleccion',
            etiqueta: 'Colección',
            requerido: true,
            siFuente: 'coleccion',
        },
        {
            clave: 'categoria_producto_id',
            clase: 'categoria',
            etiqueta: 'Categoría',
            requerido: true,
            siFuente: 'categoria',
        },
        {
            clave: 'producto_ids',
            clase: 'productos',
            etiqueta: 'Productos',
            requerido: true,
            siFuente: 'seleccion',
            ayuda: 'Solo aparecen los productos publicados.',
        },
        {
            clave: 'limite',
            clase: 'entero',
            etiqueta: 'Cantidad máxima',
            maximo: 24,
        },
    ],
    colecciones: [
        titulo(true),
        {
            clave: 'coleccion_ids',
            clase: 'colecciones',
            etiqueta: 'Colecciones',
            ayuda: 'Sin selección se muestran las colecciones destacadas visibles.',
        },
    ],
    texto_medio: [
        titulo(true),
        {
            clave: 'texto',
            clase: 'parrafo',
            etiqueta: 'Texto',
            maximo: 2000,
            requerido: true,
        },
        { clave: 'medio_id', clase: 'medio', etiqueta: 'Imagen o video' },
        { clave: 'enlace', clase: 'enlace', etiqueta: 'Enlace' },
        {
            clave: 'barrido_laser',
            clase: 'booleano',
            etiqueta:
                'Efecto de barrido láser sobre la imagen (solo si representa grabado)',
        },
    ],
    capas: [],
    preguntas: [
        titulo(true),
        {
            clave: 'categoria',
            clase: 'texto',
            etiqueta: 'Categoría de preguntas',
            maximo: 80,
            ayuda: 'Vacío = todas las preguntas publicadas.',
        },
    ],
    llamado: [
        titulo(true),
        { clave: 'texto', clase: 'parrafo', etiqueta: 'Texto', maximo: 600 },
        {
            clave: 'cta_primario',
            clase: 'enlace',
            etiqueta: 'Botón principal',
        },
        {
            clave: 'cta_secundario',
            clase: 'enlace',
            etiqueta: 'Botón secundario',
        },
    ],
    texto_largo: [
        titulo(false),
        {
            clave: 'markdown',
            clase: 'markdown',
            etiqueta: 'Texto',
            maximo: 20000,
            requerido: true,
            ayuda: 'Markdown restringido: párrafos, **negritas**, *cursivas*, listas, encabezados (##), citas y enlaces. No admite HTML ni imágenes.',
        },
    ],
    galeria: [
        titulo(false),
        { clave: 'texto', clase: 'parrafo', etiqueta: 'Texto', maximo: 600 },
        {
            clave: 'imagenes',
            clase: 'imagenes',
            etiqueta: 'Imágenes',
            requerido: true,
            maximoElementos: 5,
            maximo: 200,
            ayuda: 'De 1 a 5 imágenes de la biblioteca, en orden; la primera es la principal. El pie es opcional.',
        },
        {
            clave: 'barrido_laser',
            clase: 'booleano',
            etiqueta:
                'Efecto de barrido láser sobre la imagen principal (solo si representa grabado)',
        },
    ],
    personalizacion: [
        titulo(true),
        { clave: 'texto', clase: 'parrafo', etiqueta: 'Texto', maximo: 600 },
        {
            clave: 'pasos',
            clase: 'pasos',
            etiqueta: 'Pasos',
            requerido: true,
            maximoElementos: 6,
            maximo: 400,
            ayuda: 'Describe cómo se pide una pieza a medida. Sin plazos ni precios que no estén confirmados.',
        },
        { clave: 'medio_id', clase: 'imagen', etiqueta: 'Imagen' },
        {
            clave: 'cta_primario',
            clase: 'enlace',
            etiqueta: 'Botón principal',
        },
        {
            clave: 'cta_secundario',
            clase: 'enlace',
            etiqueta: 'Botón secundario',
        },
    ],
    envios: [
        titulo(true),
        {
            clave: 'texto',
            clase: 'parrafo',
            etiqueta: 'Texto',
            maximo: 800,
            ayuda: 'Los métodos de envío se agregan solos: los activos de Tienda en línea → Métodos de envío, con su costo y plazo si están capturados. Sin métodos activos la sección no se muestra.',
        },
        { clave: 'enlace', clase: 'enlace', etiqueta: 'Enlace' },
    ],
};

export const FUENTES_PRODUCTOS = [
    { valor: 'destacados', etiqueta: 'Productos destacados' },
    { valor: 'coleccion', etiqueta: 'De una colección' },
    { valor: 'categoria', etiqueta: 'De una categoría' },
    { valor: 'seleccion', etiqueta: 'Selección manual' },
];

export const ETIQUETAS_EFECTOS: Record<string, string> = {
    revelado: 'Revelado al desplazarse',
    parallax: 'Parallax',
    escena3d: 'Escena tridimensional',
    fijar: 'Fijar durante el desplazamiento (escritorio)',
};

export const ETIQUETAS_VARIANTES: Record<string, string> = {
    escena: 'Escena',
    imagen: 'Imagen',
    tipografico: 'Tipográfico',
    centrado: 'Centrado',
    dividido: 'Dividido',
    lista: 'Lista',
    rejilla: 'Rejilla',
    predeterminada: 'Predeterminada',
    secuencia: 'Secuencia',
    carrusel: 'Carrusel',
    destacada: 'Destacada',
    medio_derecha: 'Imagen a la derecha',
    medio_izquierda: 'Imagen a la izquierda',
    acordeon: 'Acordeón',
    dos_columnas: 'Dos columnas',
    banda: 'Banda',
    angosto: 'Angosto',
    amplio: 'Amplio',
    mosaico: 'Mosaico',
    franja: 'Franja',
    pasos: 'Pasos',
    dividida: 'Dividida',
};
