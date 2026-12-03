<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import type { EnlacePaginacion, Paginador } from '@/types';

const props = defineProps<{
    paginador: Pick<
        Paginador<unknown>,
        'current_page' | 'last_page' | 'from' | 'to' | 'total' | 'links'
    >;
}>();

const formatoNumero = new Intl.NumberFormat('es-MX');

type EnlaceVisible = {
    clave: string;
    tipo: 'anterior' | 'siguiente' | 'pagina' | 'separador';
    etiqueta: string;
    url: string | null;
    activo: boolean;
};

function clasificar(enlace: EnlacePaginacion, indice: number, total: number) {
    if (indice === 0) {
        return 'anterior' as const;
    }

    if (indice === total - 1) {
        return 'siguiente' as const;
    }

    return enlace.url === null && !/^\d+$/.test(enlace.label.trim())
        ? ('separador' as const)
        : ('pagina' as const);
}

const enlaces = computed<EnlaceVisible[]>(() =>
    props.paginador.links.map((enlace, indice, lista) => {
        const tipo = clasificar(enlace, indice, lista.length);
        const etiquetas = {
            anterior: 'Anterior',
            siguiente: 'Siguiente',
            separador: '…',
            pagina: enlace.label.trim(),
        };

        return {
            clave: `${indice}-${enlace.label}`,
            tipo,
            etiqueta: etiquetas[tipo],
            url: enlace.url,
            activo: enlace.active,
        };
    }),
);

const anterior = computed(() =>
    enlaces.value.find((enlace) => enlace.tipo === 'anterior'),
);
const siguiente = computed(() =>
    enlaces.value.find((enlace) => enlace.tipo === 'siguiente'),
);
const paginas = computed(() =>
    enlaces.value.filter(
        (enlace) => enlace.tipo === 'pagina' || enlace.tipo === 'separador',
    ),
);

const resumen = computed(() => {
    const { from, to, total } = props.paginador;

    if (total === 0 || from === null || to === null) {
        return 'Sin resultados';
    }

    return `Mostrando ${formatoNumero.format(from)}–${formatoNumero.format(to)} de ${formatoNumero.format(total)}`;
});

const claseControl =
    'inline-flex h-8 min-w-8 items-center justify-center gap-1 rounded-md px-2 text-compacto tabular-nums transition-colors duration-(--duracion-rapida) outline-none focus-visible:ring-2 focus-visible:ring-ring/50';
</script>

<template>
    <nav
        aria-label="Paginación"
        class="flex flex-col gap-2 px-4 py-3 text-compacto text-muted-foreground sm:flex-row sm:items-center sm:justify-between md:px-0"
    >
        <p class="tabular-nums" aria-live="polite">{{ resumen }}</p>

        <div v-if="paginador.last_page > 1" class="flex items-center gap-1">
            <Link
                v-if="anterior?.url"
                :href="anterior.url"
                :class="[claseControl, 'text-foreground hover:bg-accent']"
                rel="prev"
            >
                <ChevronLeft class="size-4" />
                <span class="hidden sm:inline">Anterior</span>
                <span class="sr-only sm:hidden">Página anterior</span>
            </Link>
            <span
                v-else
                :class="[claseControl, 'opacity-40']"
                aria-disabled="true"
            >
                <ChevronLeft class="size-4" />
                <span class="hidden sm:inline">Anterior</span>
            </span>

            <span class="px-2 tabular-nums sm:hidden">
                Página {{ paginador.current_page }} de
                {{ paginador.last_page }}
            </span>

            <template v-for="enlace in paginas" :key="enlace.clave">
                <span
                    v-if="enlace.tipo === 'separador'"
                    class="hidden px-1 sm:inline"
                    aria-hidden="true"
                    >…</span
                >
                <span
                    v-else-if="enlace.activo"
                    :class="[
                        claseControl,
                        'hidden border bg-surface font-medium text-foreground sm:inline-flex',
                    ]"
                    aria-current="page"
                    >{{ enlace.etiqueta }}</span
                >
                <Link
                    v-else-if="enlace.url"
                    :href="enlace.url"
                    :class="[
                        claseControl,
                        'hidden text-foreground hover:bg-accent sm:inline-flex',
                    ]"
                    :aria-label="`Página ${enlace.etiqueta}`"
                    >{{ enlace.etiqueta }}</Link
                >
            </template>

            <Link
                v-if="siguiente?.url"
                :href="siguiente.url"
                :class="[claseControl, 'text-foreground hover:bg-accent']"
                rel="next"
            >
                <span class="hidden sm:inline">Siguiente</span>
                <span class="sr-only sm:hidden">Página siguiente</span>
                <ChevronRight class="size-4" />
            </Link>
            <span
                v-else
                :class="[claseControl, 'opacity-40']"
                aria-disabled="true"
            >
                <span class="hidden sm:inline">Siguiente</span>
                <ChevronRight class="size-4" />
            </span>
        </div>
    </nav>
</template>
