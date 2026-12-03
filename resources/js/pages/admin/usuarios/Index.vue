<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Users } from '@lucide/vue';
import { computed } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { Button } from '@/components/ui/button';
import { usePermisos } from '@/composables/usePermisos';
import { create, edit, index } from '@/routes/admin/usuarios';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';

type UsuarioFila = {
    id: number;
    nombre: string;
    correo: string;
    activo: boolean;
    correo_verificado: boolean;
    dos_factores: boolean;
    roles: string[];
    ultimo_acceso: string | null;
};

type OpcionRol = {
    nombre: string;
    etiqueta: string;
    descripcion: string | null;
};

const props = defineProps<{
    usuarios: Paginador<UsuarioFila>;
    filtros: { buscar: string; rol: string; estado: string };
    roles: OpcionRol[];
    puedeCrear: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Usuarios', href: index() }],
    },
});

const { puede } = usePermisos();
const puedeEditar = computed(() => puede('seguridad.usuarios.editar'));

const opcionesRol = computed<OpcionSelector[]>(() =>
    props.roles.map((rol) => ({ valor: rol.nombre, etiqueta: rol.etiqueta })),
);

const opcionesEstado: OpcionSelector[] = [
    { valor: 'activos', etiqueta: 'Activos' },
    { valor: 'inactivos', etiqueta: 'Inactivos' },
];

const hayFiltros = computed(
    () =>
        props.filtros.buscar !== '' ||
        props.filtros.rol !== '' ||
        props.filtros.estado !== '',
);

const columnas: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Usuario' },
    { clave: 'roles', titulo: 'Roles' },
    { clave: 'activo', titulo: 'Estado' },
    { clave: 'seguridad', titulo: 'Seguridad', ocultarEnMovil: true },
    { clave: 'ultimo_acceso', titulo: 'Último acceso', ocultarEnMovil: true },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];
</script>

<template>
    <Head title="Usuarios" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Usuarios"
            descripcion="Cuentas con acceso al ERP, sus roles y su estado."
        >
            <template v-if="puedeCrear" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Nuevo usuario
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por nombre o correo"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.rol"
                    :opciones="opcionesRol"
                    etiqueta="Filtrar por rol"
                    texto-todos="Todos los roles"
                    @update:model-value="(rol) => aplicar({ rol })"
                />
                <SelectorFiltro
                    :model-value="filtros.estado"
                    :opciones="opcionesEstado"
                    etiqueta="Filtrar por estado"
                    texto-todos="Todos los estados"
                    @update:model-value="(estado) => aplicar({ estado })"
                />
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="usuarios.data"
                etiqueta="Listado de usuarios"
            >
                <template #celda-nombre="{ fila }">
                    <div class="min-w-0">
                        <Link
                            v-if="puedeEditar"
                            :href="edit(fila.id)"
                            class="font-medium text-foreground hover:underline"
                            >{{ fila.nombre }}</Link
                        >
                        <span v-else class="font-medium">{{
                            fila.nombre
                        }}</span>
                        <span class="block text-xs text-muted-foreground">{{
                            fila.correo
                        }}</span>
                    </div>
                </template>
                <template #celda-roles="{ fila }">
                    <span
                        v-if="fila.roles.length === 0"
                        class="text-muted-foreground"
                        >Sin rol</span
                    >
                    <span v-else class="whitespace-normal">{{
                        fila.roles.join(', ')
                    }}</span>
                </template>
                <template #celda-activo="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.activo ? 'Activo' : 'Inactivo'"
                        :tono="fila.activo ? 'exito' : 'neutro'"
                    />
                </template>
                <template #celda-seguridad="{ fila }">
                    <div class="flex flex-col gap-0.5">
                        <IndicadorEstado
                            :etiqueta="
                                fila.dos_factores ? '2FA activa' : 'Sin 2FA'
                            "
                            :tono="fila.dos_factores ? 'exito' : 'advertencia'"
                        />
                        <IndicadorEstado
                            :etiqueta="
                                fila.correo_verificado
                                    ? 'Correo verificado'
                                    : 'Correo sin verificar'
                            "
                            :tono="
                                fila.correo_verificado ? 'exito' : 'advertencia'
                            "
                        />
                    </div>
                </template>
                <template #celda-ultimo_acceso="{ fila }">
                    <span
                        :class="
                            fila.ultimo_acceso ? '' : 'text-muted-foreground'
                        "
                        >{{ fila.ultimo_acceso ?? 'Nunca' }}</span
                    >
                </template>
                <template #celda-acciones="{ fila }">
                    <Button
                        v-if="puedeEditar"
                        as-child
                        variant="ghost"
                        size="sm"
                        class="h-7"
                    >
                        <Link :href="edit(fila.id)">Editar</Link>
                    </Button>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="Users"
                        :titulo="
                            hayFiltros
                                ? 'Ningún usuario coincide con los filtros'
                                : 'Aún no hay usuarios'
                        "
                        :descripcion="
                            hayFiltros
                                ? 'Prueba con otra búsqueda o limpia los filtros.'
                                : undefined
                        "
                    />
                </template>
            </DataTable>

            <Paginacion :paginador="usuarios" />
        </div>
    </div>
</template>
