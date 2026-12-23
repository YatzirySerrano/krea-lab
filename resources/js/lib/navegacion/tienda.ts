import {
    CircleHelp,
    FileText,
    Images,
    Layers,
    Megaphone,
    PanelBottom,
    Search,
    Workflow,
} from '@lucide/vue';
import { edit as configuracionEdit } from '@/routes/admin/configuracion';
import { index as bannersIndex } from '@/routes/admin/contenido/banners';
import { index as escenasIndex } from '@/routes/admin/contenido/escenas';
import { index as lineasIndex } from '@/routes/admin/contenido/lineas';
import { index as mediosIndex } from '@/routes/admin/contenido/medios';
import { index as paginasIndex } from '@/routes/admin/contenido/paginas';
import { index as preguntasIndex } from '@/routes/admin/contenido/preguntas';
import type { GrupoNavegacion } from './tipos';

/** Grupo «Tienda en línea» del ERP. Solo pantallas que existen. */
export const grupoTienda: GrupoNavegacion = {
    clave: 'tienda',
    titulo: 'Tienda en línea',
    elementos: [
        {
            titulo: 'Páginas',
            href: paginasIndex.url(),
            icono: FileText,
            permiso: 'contenido.paginas.consultar',
        },
        {
            titulo: 'Medios',
            href: mediosIndex.url(),
            icono: Images,
            permiso: 'contenido.medios.gestionar',
        },
        {
            titulo: 'Líneas de negocio',
            href: lineasIndex.url(),
            icono: Layers,
            permiso: 'contenido.lineas.gestionar',
        },
        {
            titulo: 'Escenas del proceso',
            href: escenasIndex.url(),
            icono: Workflow,
            permiso: 'contenido.lineas.gestionar',
        },
        {
            titulo: 'Preguntas frecuentes',
            href: preguntasIndex.url(),
            icono: CircleHelp,
            permiso: 'contenido.preguntas.gestionar',
        },
        {
            titulo: 'Anuncios',
            href: bannersIndex.url(),
            icono: Megaphone,
            permiso: 'contenido.banners.gestionar',
        },
        {
            titulo: 'Pie de página',
            href: configuracionEdit.url('pie_pagina'),
            icono: PanelBottom,
            permiso: 'contenido.paginas.consultar',
        },
        {
            titulo: 'SEO global',
            href: configuracionEdit.url('seo'),
            icono: Search,
            permiso: 'contenido.seo.gestionar',
        },
    ],
};
