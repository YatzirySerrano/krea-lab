/**
 * Tipos de las pantallas del ERP de contenido (props de `App\Http\Controllers\Admin\Contenido\*`).
 * El contrato público de la tienda vive en `types/contenido.ts`.
 */
import type { Medio } from './contenido';

export type OpcionId = { id: number; nombre: string };

export type TipoSeccionOpcion = {
    valor: string;
    etiqueta: string;
    variantes: string[];
    efectos: string[];
};

export type EnlaceDatos = { texto: string; url: string };

/** `datos` de una sección tal como se guardan (snake_case). */
export type DatosSeccion = Record<string, unknown>;

export type SeccionEditable = {
    id: number;
    tipo: string;
    tipoEtiqueta: string;
    variante: string;
    ancla: string | null;
    superficie: string;
    efectos: Record<string, boolean>;
    datos: DatosSeccion;
    visible: boolean;
};

export type MedioOpcion = {
    id: number;
    tipo: 'imagen' | 'video';
    nombre: string;
    alt: string | null;
    miniatura: string | null;
};

export type OpcionesEditor = {
    medios: MedioOpcion[];
    colecciones: OpcionId[];
    categorias: OpcionId[];
    productos: (OpcionId & { estado: string })[];
};

export type PaginaFila = {
    id: number;
    titulo: string;
    slug: string;
    tipo: string;
    tipoEtiqueta: string;
    estado: string;
    publicada: boolean;
    pendienteAprobacion: boolean;
    cambiosSinPublicar: boolean;
    secciones: number;
    actualizadaEn: string | null;
    url: string | null;
};

export type PaginaEditable = {
    id: number;
    titulo: string;
    slug: string;
    tipo: string;
    tipoEtiqueta: string;
    estado: string;
    publicada: boolean;
    url: string | null;
    publicadaEn: string | null;
    cambiosSinPublicar: boolean;
    requiereAprobacionLegal: boolean;
    pendienteAprobacion: boolean;
    aprobadaEn: string | null;
    aprobadaPor: string | null;
    seo: {
        seo_titulo: string | null;
        seo_descripcion: string | null;
        seo_imagen_id: number | null;
        seo_canonica: string | null;
        indexable: boolean;
    };
    secciones: SeccionEditable[];
};

export type PermisosEditor = {
    editar: boolean;
    publicar: boolean;
    aprobarLegal: boolean;
    seo: boolean;
};

export type MedioFila = {
    id: number;
    tipo: 'imagen' | 'video';
    nombre: string;
    mime: string;
    tamanoBytes: number;
    ancho: number | null;
    alto: number | null;
    variantes: number;
    texto_alternativo: string | null;
    es_decorativa: boolean;
    foco_x: number;
    foco_y: number;
    credito: string | null;
    licencia: string | null;
    medio: Medio;
    subidoEn: string | null;
};

export type MedioSimple = { id: number; nombre: string; tipo: string };

export type LineaFila = {
    id: number;
    titulo: string;
    slug: string;
    resumen: string;
    descripcion: string | null;
    archivo_medio_id: number | null;
    pagina_contenido_id: number | null;
    categoria_producto_id: number | null;
    coleccion_id: number | null;
    orden: number;
    visible: boolean;
    disponible: boolean;
    publicada: boolean;
    miniatura: string | null;
    destino: string | null;
};

export type EscenaFila = {
    id: number;
    palabra: string;
    frase: string;
    archivo_medio_id: number | null;
    orden: number;
    visible: boolean;
    miniatura: string | null;
};

export type PreguntaFila = {
    id: number;
    pregunta: string;
    respuesta: string;
    categoria: string | null;
    orden: number;
    publicada: boolean;
};

export type BannerFila = {
    id: number;
    texto: string;
    enlace_texto: string | null;
    enlace_url: string | null;
    inicia_en: string | null;
    termina_en: string | null;
    visible: boolean;
    orden: number;
    vigente: boolean;
};
