<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    Archive,
    Building2,
    ChevronRight,
    Hash,
    Percent,
    Ruler,
    Settings,
    Shapes,
} from '@lucide/vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { index } from '@/routes/admin/configuracion';
import type { SeccionConfiguracion } from '@/types/configuracion';

defineProps<{
    secciones: SeccionConfiguracion[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Configuración', href: index() }],
    },
});

const iconos: Record<string, LucideIcon> = {
    empresa: Building2,
    auditoria: Archive,
    unidades: Ruler,
    impuestos: Percent,
    categorias_materiales: Shapes,
    folios: Hash,
};
</script>

<template>
    <Head title="Configuración" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Configuración"
            descripcion="Parámetros generales y catálogos del sistema. Solo se muestran las secciones a las que tienes acceso."
        />

        <nav class="px-4 py-6 md:px-6" aria-label="Secciones de configuración">
            <ul class="max-w-3xl divide-y rounded-md border bg-surface">
                <li v-for="seccion in secciones" :key="seccion.clave">
                    <Link
                        :href="seccion.href"
                        class="group flex items-start gap-3 px-4 py-3 outline-none hover:bg-surface-sunken focus-visible:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-ring/50"
                    >
                        <component
                            :is="iconos[seccion.clave] ?? Settings"
                            class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1">
                            <span
                                class="block text-compacto font-medium text-foreground"
                                >{{ seccion.titulo }}</span
                            >
                            <span class="block text-xs text-muted-foreground">{{
                                seccion.descripcion
                            }}</span>
                        </span>
                        <ChevronRight
                            class="mt-0.5 size-4 shrink-0 text-muted-foreground transition-transform duration-(--duracion-rapida) group-hover:translate-x-0.5"
                            aria-hidden="true"
                        />
                    </Link>
                </li>
            </ul>
        </nav>
    </div>
</template>
