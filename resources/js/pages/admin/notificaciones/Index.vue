<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowUpRight, Bell, CheckCheck, Settings2 } from '@lucide/vue';
import { ref } from 'vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    index,
    leer,
    leerTodas,
    preferencias,
} from '@/routes/admin/notificaciones';
import type { Paginador } from '@/types';
import type { NotificacionFila } from '@/types/configuracion';

const props = defineProps<{
    notificaciones: Paginador<NotificacionFila>;
    filtros: { estado: '' | 'no_leidas' };
    totalNoLeidas: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Notificaciones', href: index() }],
    },
});

const formatoNumero = new Intl.NumberFormat('es-MX');

const filtrosEstado: { valor: '' | 'no_leidas'; etiqueta: string }[] = [
    { valor: '', etiqueta: 'Todas' },
    { valor: 'no_leidas', etiqueta: 'Sin leer' },
];

const marcando = ref<string | null>(null);
const marcandoTodas = ref(false);

function hrefFiltro(valor: '' | 'no_leidas') {
    return valor === '' ? index() : index({ query: { estado: valor } });
}

function marcarLeida(notificacion: NotificacionFila): void {
    router.visit(leer(notificacion.id), {
        preserveScroll: true,
        onStart: () => {
            marcando.value = notificacion.id;
        },
        onFinish: () => {
            marcando.value = null;
        },
    });
}

function marcarTodas(): void {
    router.visit(leerTodas(), {
        preserveScroll: true,
        onStart: () => {
            marcandoTodas.value = true;
        },
        onFinish: () => {
            marcandoTodas.value = false;
        },
    });
}
</script>

<template>
    <Head title="Notificaciones" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Notificaciones"
            :descripcion="
                props.totalNoLeidas === 0
                    ? 'No tienes notificaciones sin leer.'
                    : `${formatoNumero.format(props.totalNoLeidas)} sin leer.`
            "
        >
            <template #acciones>
                <Button as-child variant="ghost" size="sm">
                    <Link :href="preferencias()">
                        <Settings2 />
                        Preferencias
                    </Link>
                </Button>
                <Button
                    v-if="totalNoLeidas > 0"
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="marcandoTodas"
                    @click="marcarTodas"
                >
                    <Spinner v-if="marcandoTodas" />
                    <CheckCheck v-else />
                    Marcar todas como leídas
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-3 py-4 md:px-6">
            <nav
                class="mx-4 flex gap-1 md:mx-0"
                aria-label="Filtrar notificaciones"
            >
                <Link
                    v-for="opcion in filtrosEstado"
                    :key="opcion.valor"
                    :href="hrefFiltro(opcion.valor)"
                    preserve-scroll
                    class="rounded-md px-2.5 py-1 text-compacto text-muted-foreground hover:bg-surface-sunken hover:text-foreground"
                    :class="
                        filtros.estado === opcion.valor
                            ? 'bg-surface-sunken font-medium text-foreground'
                            : ''
                    "
                    :aria-current="
                        filtros.estado === opcion.valor ? 'page' : undefined
                    "
                >
                    {{ opcion.etiqueta }}
                </Link>
            </nav>

            <section
                class="border-y bg-surface md:rounded-md md:border"
                aria-label="Listado de notificaciones"
            >
                <ul v-if="notificaciones.data.length > 0" class="divide-y">
                    <li
                        v-for="notificacion in notificaciones.data"
                        :key="notificacion.id"
                        class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-start sm:gap-3"
                        :data-leida="notificacion.leida"
                    >
                        <span
                            class="mt-1.5 hidden size-1.5 shrink-0 rounded-full sm:block"
                            :class="
                                notificacion.leida
                                    ? 'bg-transparent'
                                    : 'bg-brand'
                            "
                            aria-hidden="true"
                        />
                        <div class="min-w-0 flex-1 space-y-0.5">
                            <p
                                class="text-compacto"
                                :class="
                                    notificacion.leida
                                        ? 'text-muted-foreground'
                                        : 'font-medium text-foreground'
                                "
                            >
                                <span v-if="!notificacion.leida" class="sr-only"
                                    >Sin leer:
                                </span>
                                {{ notificacion.titulo }}
                            </p>
                            <p
                                v-if="notificacion.mensaje"
                                class="text-compacto text-foreground/80"
                            >
                                {{ notificacion.mensaje }}
                            </p>
                            <p
                                v-if="notificacion.fecha"
                                class="text-xs text-muted-foreground"
                            >
                                {{ notificacion.fecha }}
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-1">
                            <Button
                                v-if="notificacion.enlace"
                                as-child
                                variant="ghost"
                                size="sm"
                                class="h-7"
                            >
                                <Link :href="notificacion.enlace.href">
                                    {{ notificacion.enlace.etiqueta }}
                                    <ArrowUpRight />
                                </Link>
                            </Button>
                            <Button
                                v-if="!notificacion.leida"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7"
                                :disabled="marcando === notificacion.id"
                                @click="marcarLeida(notificacion)"
                            >
                                <Spinner v-if="marcando === notificacion.id" />
                                Marcar como leída
                            </Button>
                        </div>
                    </li>
                </ul>
                <EstadoVacio
                    v-else
                    :icono="Bell"
                    :titulo="
                        filtros.estado === 'no_leidas'
                            ? 'No tienes notificaciones sin leer'
                            : 'Aún no tienes notificaciones'
                    "
                    descripcion="Aquí aparecerán las alertas internas del sistema, como inventario bajo."
                />
            </section>

            <Paginacion
                v-if="notificaciones.last_page > 1"
                :paginador="notificaciones"
            />
        </div>
    </div>
</template>
