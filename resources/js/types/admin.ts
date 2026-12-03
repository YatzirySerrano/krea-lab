export type TonoSemantico =
    | 'neutro'
    | 'exito'
    | 'advertencia'
    | 'peligro'
    | 'info';

export type EnlacePaginacion = {
    url: string | null;
    label: string;
    active: boolean;
    page?: number | null;
};

/**
 * Serialización JSON de `LengthAwarePaginator` (`->paginate()->withQueryString()`).
 */
export type Paginador<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page?: number;
    from: number | null;
    to: number | null;
    total: number;
    links: EnlacePaginacion[];
    first_page_url?: string;
    last_page_url?: string;
    next_page_url?: string | null;
    prev_page_url?: string | null;
    path?: string;
};

export type AlineacionColumna = 'izquierda' | 'centro' | 'derecha';

export type ColumnaTabla = {
    clave: string;
    titulo: string;
    alineacion?: AlineacionColumna;
    ancho?: string;
    ocultarEnMovil?: boolean;
    class?: string;
};

export type ValorFiltro = string | number | boolean | null | undefined;

export type OpcionSelector = {
    valor: string;
    etiqueta: string;
};

export type EmpresaPublica = {
    nombre: string;
    telefono: string | null;
    correo: string | null;
    horario: string | null;
};
