<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ScrollText } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { index, show } from '@/routes/admin/auditoria';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';

type RegistroFila = {
    id: number;
    fecha: string | null;
    usuario: string | null;
    accion: string;
    modulo: string;
    entidad: string | null;
    descripcion: string | null;
    origen: string | null;
    direccion_ip: string | null;
};

type FiltrosAuditoria = {
    buscar: string;
    modulo: string;
    accion: string;
    usuario_id: string | number;
    desde: string;
    hasta: string;
};

const props = defineProps<{
    registros: Paginador<RegistroFila>;
    filtros: FiltrosAuditoria;
    opciones: {
        modulos: string[];
        acciones: string[];
        usuarios: { id: number; nombre: string }[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Auditoría', href: index() }],
    },
});

const page = usePage();
const errores = computed(
    () => page.props.errors as Record<string, string | undefined>,
);

const opcionesModulo = computed<OpcionSelector[]>(() =>
    props.opciones.modulos.map((modulo) => ({
        valor: modulo,
        etiqueta: modulo,
    })),
);
const opcionesAccion = computed<OpcionSelector[]>(() =>
    props.opciones.acciones.map((accion) => ({
        valor: accion,
        etiqueta: accion,
    })),
);
const opcionesUsuario = computed<OpcionSelector[]>(() =>
    props.opciones.usuarios.map((usuario) => ({
        valor: String(usuario.id),
        etiqueta: usuario.nombre,
    })),
);

const hayFiltros = computed(() =>
    Object.values(props.filtros).some((valor) => String(valor) !== ''),
);

const columnas: ColumnaTabla[] = [
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'usuario', titulo: 'Usuario' },
    { clave: 'modulo', titulo: 'Módulo', ocultarEnMovil: true },
    { clave: 'accion', titulo: 'Acción' },
    { clave: 'descripcion', titulo: 'Descripción', ocultarEnMovil: true },
    { clave: 'entidad', titulo: 'Entidad', ocultarEnMovil: true },
    { clave: 'direccion_ip', titulo: 'IP', ocultarEnMovil: true },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

const claseFecha =
    'h-8 w-auto text-compacto md:text-compacto [color-scheme:light] dark:[color-scheme:dark]';
</script>

<template>
    <Head title="Auditoría" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Auditoría"
            descripcion="Bitácora inmutable de operaciones relevantes del sistema."
        />

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar en descripción o usuario"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.modulo"
                    :opciones="opcionesModulo"
                    etiqueta="Filtrar por módulo"
                    texto-todos="Todos los módulos"
                    @update:model-value="(modulo) => aplicar({ modulo })"
                />
                <SelectorFiltro
                    :model-value="filtros.accion"
                    :opciones="opcionesAccion"
                    etiqueta="Filtrar por acción"
                    texto-todos="Todas las acciones"
                    @update:model-value="(accion) => aplicar({ accion })"
                />
                <SelectorFiltro
                    :model-value="String(filtros.usuario_id)"
                    :opciones="opcionesUsuario"
                    etiqueta="Filtrar por usuario"
                    texto-todos="Todos los usuarios"
                    @update:model-value="
                        (usuario_id) => aplicar({ usuario_id })
                    "
                />
                <div class="flex items-center gap-1.5">
                    <label
                        for="filtro-desde"
                        class="text-xs text-muted-foreground"
                        >Desde</label
                    >
                    <Input
                        id="filtro-desde"
                        type="date"
                        :model-value="filtros.desde"
                        :class="claseFecha"
                        @change="
                            (evento: Event) =>
                                aplicar({
                                    desde: (evento.target as HTMLInputElement)
                                        .value,
                                })
                        "
                    />
                    <label
                        for="filtro-hasta"
                        class="text-xs text-muted-foreground"
                        >Hasta</label
                    >
                    <Input
                        id="filtro-hasta"
                        type="date"
                        :model-value="filtros.hasta"
                        :min="filtros.desde || undefined"
                        :aria-invalid="errores.hasta ? true : undefined"
                        :class="claseFecha"
                        @change="
                            (evento: Event) =>
                                aplicar({
                                    hasta: (evento.target as HTMLInputElement)
                                        .value,
                                })
                        "
                    />
                </div>
            </template>
        </BarraFiltros>

        <div
            v-if="errores.desde || errores.hasta || errores.usuario_id"
            class="px-4 pb-2 md:px-6"
        >
            <InputError :message="errores.desde" />
            <InputError :message="errores.hasta" />
            <InputError :message="errores.usuario_id" />
        </div>

        <div class="md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="registros.data"
                etiqueta="Registros de auditoría"
            >
                <template #celda-fecha="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="text-foreground hover:underline"
                        >{{ fila.fecha ?? '—' }}</Link
                    >
                </template>
                <template #celda-usuario="{ fila }">
                    <span
                        :class="fila.usuario ? '' : 'text-muted-foreground'"
                        >{{ fila.usuario ?? 'Sistema' }}</span
                    >
                </template>
                <template #celda-accion="{ fila }">
                    <code class="font-mono text-xs">{{ fila.accion }}</code>
                </template>
                <template #celda-descripcion="{ fila }">
                    <span
                        class="block max-w-sm truncate"
                        :title="fila.descripcion ?? undefined"
                        >{{ fila.descripcion ?? '—' }}</span
                    >
                </template>
                <template #celda-direccion_ip="{ fila }">
                    <span class="font-mono text-xs text-muted-foreground">{{
                        fila.direccion_ip ?? '—'
                    }}</span>
                </template>
                <template #celda-acciones="{ fila }">
                    <Link
                        :href="show(fila.id)"
                        class="text-xs font-medium text-foreground hover:underline"
                        :aria-label="`Ver detalle del registro ${fila.id}`"
                        >Ver</Link
                    >
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="ScrollText"
                        :titulo="
                            hayFiltros
                                ? 'Ningún registro coincide con los filtros'
                                : 'Aún no hay registros de auditoría'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Ajusta los filtros o el rango de fechas.'
                                : undefined
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="registros" />
        </div>
    </div>
</template>
