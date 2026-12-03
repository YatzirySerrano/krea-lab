<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { computed } from 'vue';
import DataTable from '@/components/admin/DataTable.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { index, show } from '@/routes/admin/auditoria';
import type { BreadcrumbItem, ColumnaTabla } from '@/types';

type Cambio = {
    campo: string;
    anterior: unknown;
    nuevo: unknown;
};

type RegistroDetalle = {
    id: number;
    fecha: string | null;
    usuario: string | null;
    usuario_id: number | null;
    accion: string;
    modulo: string;
    entidad_tipo: string | null;
    entidad_id: number | string | null;
    descripcion: string | null;
    motivo: string | null;
    direccion_ip: string | null;
    agente_usuario: string | null;
    id_correlacion: string | null;
    origen: string | null;
    contexto: unknown;
    cambios: Cambio[];
};

const props = defineProps<{
    registro: RegistroDetalle;
}>();

defineOptions({
    layout: (paginaProps: { registro: { id: number } }) => ({
        breadcrumbs: [
            { title: 'Auditoría', href: index() },
            {
                title: `Registro #${paginaProps.registro.id}`,
                href: show(paginaProps.registro.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

function esVacio(valor: unknown): boolean {
    return valor === null || valor === undefined || valor === '';
}

function formatearValor(valor: unknown): string {
    if (esVacio(valor)) {
        return '—';
    }

    if (typeof valor === 'object') {
        return JSON.stringify(valor);
    }

    return String(valor);
}

const metadatos = computed(() => {
    const r = props.registro;
    const entidad = r.entidad_tipo
        ? `${r.entidad_tipo}${esVacio(r.entidad_id) ? '' : ` #${String(r.entidad_id)}`}`
        : null;

    return [
        { etiqueta: 'Fecha', valor: r.fecha, mono: false },
        {
            etiqueta: 'Usuario',
            valor: r.usuario
                ? `${r.usuario}${r.usuario_id ? ` (ID ${r.usuario_id})` : ''}`
                : 'Sistema',
            mono: false,
        },
        { etiqueta: 'Módulo', valor: r.modulo, mono: false },
        { etiqueta: 'Acción', valor: r.accion, mono: true },
        { etiqueta: 'Entidad', valor: entidad, mono: false },
        { etiqueta: 'Origen', valor: r.origen, mono: false },
        { etiqueta: 'Dirección IP', valor: r.direccion_ip, mono: true },
        { etiqueta: 'ID de correlación', valor: r.id_correlacion, mono: true },
        { etiqueta: 'Agente de usuario', valor: r.agente_usuario, mono: true },
    ];
});

const hayContexto = computed(() => {
    const contexto = props.registro.contexto;

    if (contexto === null || contexto === undefined || contexto === '') {
        return false;
    }

    if (Array.isArray(contexto)) {
        return contexto.length > 0;
    }

    return typeof contexto !== 'object' || Object.keys(contexto).length > 0;
});

const contextoFormateado = computed(() =>
    JSON.stringify(props.registro.contexto, null, 2),
);

const columnasCambios: ColumnaTabla[] = [
    { clave: 'campo', titulo: 'Campo', ancho: '20%' },
    { clave: 'anterior', titulo: 'Valor anterior', ancho: '40%' },
    { clave: 'nuevo', titulo: 'Valor nuevo', ancho: '40%' },
];
</script>

<template>
    <Head :title="`Auditoría #${registro.id}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="`Registro #${registro.id}`"
            :descripcion="registro.descripcion ?? undefined"
        >
            <template #acciones>
                <Button as-child variant="outline" size="sm">
                    <Link :href="index()">
                        <ArrowLeft />
                        Volver a la bitácora
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <div class="flex max-w-5xl flex-col gap-6 px-4 py-6 md:px-6">
            <section
                class="rounded-md border bg-surface"
                aria-labelledby="seccion-metadatos"
            >
                <h2
                    id="seccion-metadatos"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Datos del registro
                </h2>
                <dl class="divide-y text-compacto">
                    <div
                        v-for="dato in metadatos"
                        :key="dato.etiqueta"
                        class="grid gap-1 px-4 py-2 sm:grid-cols-[12rem_minmax(0,1fr)] sm:gap-4"
                    >
                        <dt class="text-muted-foreground">
                            {{ dato.etiqueta }}
                        </dt>
                        <dd
                            class="min-w-0 break-words"
                            :class="[
                                dato.mono ? 'font-mono text-xs' : '',
                                esVacio(dato.valor)
                                    ? 'text-muted-foreground'
                                    : '',
                            ]"
                        >
                            {{ esVacio(dato.valor) ? '—' : dato.valor }}
                        </dd>
                    </div>
                    <div
                        v-if="registro.motivo"
                        class="grid gap-1 px-4 py-2 sm:grid-cols-[12rem_minmax(0,1fr)] sm:gap-4"
                    >
                        <dt class="text-muted-foreground">Motivo</dt>
                        <dd class="min-w-0 break-words whitespace-pre-line">
                            {{ registro.motivo }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section
                aria-labelledby="seccion-cambios"
                class="flex flex-col gap-2"
            >
                <h2 id="seccion-cambios" class="text-compacto font-medium">
                    Cambios
                </h2>
                <DataTable
                    :columnas="columnasCambios"
                    :filas="registro.cambios"
                    :clave-fila="(fila) => fila.campo"
                    etiqueta="Comparación de valores anteriores y nuevos"
                    titulo-vacio="Este registro no incluye cambios de valores"
                >
                    <template #celda-campo="{ fila }">
                        <code class="font-mono text-xs">{{ fila.campo }}</code>
                    </template>
                    <template #celda-anterior="{ fila }">
                        <span
                            class="block font-mono text-xs break-all whitespace-pre-wrap"
                            :class="
                                esVacio(fila.anterior)
                                    ? 'text-muted-foreground'
                                    : 'text-danger-foreground'
                            "
                            >{{ formatearValor(fila.anterior) }}</span
                        >
                    </template>
                    <template #celda-nuevo="{ fila }">
                        <span
                            class="block font-mono text-xs break-all whitespace-pre-wrap"
                            :class="
                                esVacio(fila.nuevo)
                                    ? 'text-muted-foreground'
                                    : 'text-success-foreground'
                            "
                            >{{ formatearValor(fila.nuevo) }}</span
                        >
                    </template>
                </DataTable>
            </section>

            <section
                v-if="hayContexto"
                aria-labelledby="seccion-contexto"
                class="flex flex-col gap-2"
            >
                <h2 id="seccion-contexto" class="text-compacto font-medium">
                    Contexto
                </h2>
                <pre
                    class="overflow-x-auto rounded-md border bg-surface-sunken p-4 font-mono text-xs leading-relaxed"
                    >{{ contextoFormateado }}</pre>
            </section>
        </div>
    </div>
</template>
