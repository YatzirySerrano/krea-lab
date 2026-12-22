import type { LucideIcon } from '@lucide/vue';

export type ElementoNavegacion = {
    titulo: string;
    href: string;
    icono: LucideIcon;
    permiso: string;
};

export type GrupoNavegacion = {
    clave: string;
    titulo: string;
    elementos: ElementoNavegacion[];
};
