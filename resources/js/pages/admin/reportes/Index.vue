<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { computed } from 'vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { index } from '@/routes/admin/reportes';
import { index as exportacionesIndex } from '@/routes/admin/reportes/exportaciones';

type Entrada = {
    titulo: string;
    descripcion: string;
    grupo: string;
    href: string;
};

const props = defineProps<{
    reportes: (Entrada & { clave: string })[];
    enlaces: Entrada[];
    puedeExportar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Reportes', href: index() }],
    },
});

/** Orden fijo de grupos; los reportes de otros módulos se intercalan en su grupo. */
const ordenGrupos = [
    'Ventas',
    'Finanzas',
    'Compras',
    'Inventario',
    'Producción',
    'Posventa',
    'Personal',
];

const grupos = computed(() => {
    const todos: Entrada[] = [...props.reportes, ...props.enlaces];
    const nombres = [...new Set(todos.map((entrada) => entrada.grupo))].sort(
        (a, b) => ordenGrupos.indexOf(a) - ordenGrupos.indexOf(b),
    );

    return nombres.map((nombre) => ({
        nombre,
        entradas: todos.filter((entrada) => entrada.grupo === nombre),
    }));
});
</script>

<template>
    <Head title="Reportes" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Reportes"
            descripcion="Información gerencial con las mismas fórmulas del tablero. Solo ves los reportes y columnas que permiten tus permisos."
        >
            <template v-if="puedeExportar" #acciones>
                <Link
                    :href="exportacionesIndex()"
                    class="text-compacto text-muted-foreground hover:underline"
                    >Mis exportaciones</Link
                >
            </template>
        </PageHeader>

        <div class="grid gap-6 px-4 py-6 md:px-6 lg:grid-cols-2">
            <section
                v-for="grupo in grupos"
                :key="grupo.nombre"
                class="rounded-md border bg-surface"
                :aria-labelledby="`grupo-${grupo.nombre}`"
            >
                <h2
                    :id="`grupo-${grupo.nombre}`"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    {{ grupo.nombre }}
                </h2>
                <ul class="divide-y">
                    <li v-for="entrada in grupo.entradas" :key="entrada.href">
                        <Link
                            :href="entrada.href"
                            class="group flex items-center gap-3 px-4 py-2.5 text-compacto transition-colors duration-(--duracion-rapida) outline-none hover:bg-accent focus-visible:bg-accent"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium">{{
                                    entrada.titulo
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ entrada.descripcion }}</span
                                >
                            </span>
                            <ArrowRight
                                class="size-4 shrink-0 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100"
                            />
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
