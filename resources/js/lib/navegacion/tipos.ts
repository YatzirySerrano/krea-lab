import type { LucideIcon } from '@lucide/vue';

export type ElementoNavegacion = {
    titulo: string;
    href: string;
    icono: LucideIcon;
    /** Permiso requerido; con una lista basta cualquiera de ellos. La autorización real vive en el servidor. */
    permiso: string | string[];
};

export type GrupoNavegacion = {
    clave: string;
    titulo: string;
    elementos: ElementoNavegacion[];
};
