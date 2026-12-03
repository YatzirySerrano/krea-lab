import { usePage } from '@inertiajs/vue3';
import type { ComputedRef } from 'vue';
import { computed } from 'vue';

export type UsePermisosReturn = {
    permisos: ComputedRef<ReadonlySet<string>>;
    roles: ComputedRef<readonly string[]>;
    accesoErp: ComputedRef<boolean>;
    puede: (permiso: string) => boolean;
    puedeAlguno: (permisos: readonly string[]) => boolean;
};

/**
 * Lee los permisos efectivos compartidos por `HandleInertiaRequests`.
 * Solo sirve para mostrar u ocultar navegación y acciones: el servidor
 * vuelve a autorizar cada operación.
 */
export function usePermisos(): UsePermisosReturn {
    const page = usePage();

    const permisos = computed<ReadonlySet<string>>(
        () => new Set(page.props.auth?.permisos ?? []),
    );
    const roles = computed<readonly string[]>(
        () => page.props.auth?.roles ?? [],
    );
    const accesoErp = computed<boolean>(
        () => page.props.auth?.accesoErp === true,
    );

    function puede(permiso: string): boolean {
        return permisos.value.has(permiso);
    }

    function puedeAlguno(lista: readonly string[]): boolean {
        return lista.some((permiso) => permisos.value.has(permiso));
    }

    return { permisos, roles, accesoErp, puede, puedeAlguno };
}
