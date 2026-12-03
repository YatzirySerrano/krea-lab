<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, ClipboardList } from '@lucide/vue';
import { computed } from 'vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { usePermisos } from '@/composables/usePermisos';
import { filtrarNavegacion, navegacionAdmin } from '@/lib/navegacionAdmin';
import { panel } from '@/routes/admin';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Panel', href: panel() }],
    },
});

const page = usePage();
const { puede } = usePermisos();

const nombre = computed(() => page.props.auth.user?.name ?? '');

const accesos = computed(() =>
    filtrarNavegacion(navegacionAdmin, puede).flatMap((grupo) =>
        grupo.elementos
            .filter((elemento) => elemento.href !== panel.url())
            .map((elemento) => ({ ...elemento, grupo: grupo.titulo })),
    ),
);
</script>

<template>
    <Head title="Panel" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="nombre ? `Hola, ${nombre}` : 'Panel'"
            descripcion="Resumen operativo de KREA LAB."
        />

        <div class="grid gap-6 px-4 py-6 md:px-6 lg:grid-cols-3">
            <section
                class="rounded-md border bg-surface lg:col-span-2"
                aria-labelledby="panel-operacion"
            >
                <h2
                    id="panel-operacion"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Operación
                </h2>
                <EstadoVacio
                    :icono="ClipboardList"
                    titulo="Aún no hay información operativa"
                    descripcion="Los indicadores de ventas, pedidos, producción e inventario aparecerán aquí cuando esos módulos estén en uso y se registren movimientos."
                />
            </section>

            <section
                v-if="accesos.length > 0"
                class="rounded-md border bg-surface"
                aria-labelledby="panel-accesos"
            >
                <h2
                    id="panel-accesos"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Accesos disponibles
                </h2>
                <ul class="divide-y">
                    <li v-for="acceso in accesos" :key="acceso.href">
                        <Link
                            :href="acceso.href"
                            class="group flex items-center gap-3 px-4 py-2.5 text-compacto transition-colors duration-(--duracion-rapida) outline-none hover:bg-accent focus-visible:bg-accent"
                        >
                            <component
                                :is="acceso.icono"
                                class="size-4 text-muted-foreground"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium">{{
                                    acceso.titulo
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ acceso.grupo }}</span
                                >
                            </span>
                            <ArrowRight
                                class="size-4 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100"
                            />
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
