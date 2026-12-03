<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Plus, ShieldCheck } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { create, destroy, edit, index } from '@/routes/admin/roles';
import type { ColumnaTabla } from '@/types';

type RolFila = {
    id: number;
    nombre: string;
    etiqueta: string;
    descripcion: string | null;
    es_sistema: boolean;
    usuarios: number;
    permisos: number;
    puedeEditar: boolean;
    puedeEliminar: boolean;
};

defineProps<{
    roles: RolFila[];
    puedeCrear: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Roles', href: index() }],
    },
});

const page = usePage();
const errorRol = computed(
    () => (page.props.errors as Record<string, string | undefined>).rol,
);

const formatoNumero = new Intl.NumberFormat('es-MX');

const columnas: ColumnaTabla[] = [
    { clave: 'etiqueta', titulo: 'Rol' },
    { clave: 'es_sistema', titulo: 'Tipo', ocultarEnMovil: true },
    { clave: 'usuarios', titulo: 'Usuarios', alineacion: 'derecha' },
    {
        clave: 'permisos',
        titulo: 'Permisos',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];

const rolPorEliminar = ref<RolFila | null>(null);
const dialogoAbierto = ref(false);
const eliminando = ref(false);

function pedirEliminacion(rol: RolFila): void {
    rolPorEliminar.value = rol;
    dialogoAbierto.value = true;
}

function eliminar(): void {
    if (!rolPorEliminar.value) {
        return;
    }

    router.visit(destroy(rolPorEliminar.value.id), {
        preserveScroll: true,
        onStart: () => {
            eliminando.value = true;
        },
        onFinish: () => {
            eliminando.value = false;
            dialogoAbierto.value = false;
        },
    });
}
</script>

<template>
    <Head title="Roles" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Roles"
            descripcion="Conjuntos de permisos que se asignan a los usuarios."
        >
            <template v-if="puedeCrear" #acciones>
                <Button as-child size="sm">
                    <Link :href="create()">
                        <Plus />
                        Nuevo rol
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 py-4 md:px-6">
            <Aviso v-if="errorRol" tono="peligro" class="mx-4 md:mx-0">
                {{ errorRol }}
            </Aviso>

            <DataTable
                :columnas="columnas"
                :filas="roles"
                etiqueta="Listado de roles"
            >
                <template #celda-etiqueta="{ fila }">
                    <div class="min-w-0 whitespace-normal">
                        <Link
                            :href="edit(fila.id)"
                            class="font-medium text-foreground hover:underline"
                            >{{ fila.etiqueta }}</Link
                        >
                        <span
                            v-if="fila.descripcion"
                            class="block max-w-md text-xs text-muted-foreground"
                            >{{ fila.descripcion }}</span
                        >
                    </div>
                </template>
                <template #celda-es_sistema="{ fila }">
                    <span
                        :class="
                            fila.es_sistema
                                ? 'text-muted-foreground'
                                : 'text-foreground'
                        "
                        >{{
                            fila.es_sistema ? 'Sistema' : 'Personalizado'
                        }}</span
                    >
                </template>
                <template #celda-usuarios="{ fila }">
                    {{ formatoNumero.format(fila.usuarios) }}
                </template>
                <template #celda-permisos="{ fila }">
                    {{ formatoNumero.format(fila.permisos) }}
                </template>
                <template #celda-acciones="{ fila }">
                    <div class="flex justify-end gap-1">
                        <Button as-child variant="ghost" size="sm" class="h-7">
                            <Link :href="edit(fila.id)">{{
                                fila.puedeEditar ? 'Editar' : 'Ver'
                            }}</Link>
                        </Button>
                        <Button
                            v-if="fila.puedeEliminar"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7 text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                            @click="pedirEliminacion(fila)"
                        >
                            Eliminar
                        </Button>
                    </div>
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="ShieldCheck"
                        titulo="Aún no hay roles"
                    />
                </template>
            </DataTable>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoAbierto"
            :titulo="
                rolPorEliminar
                    ? `¿Eliminar el rol «${rolPorEliminar.etiqueta}»?`
                    : '¿Eliminar el rol?'
            "
            descripcion="Esta acción no se puede deshacer. Solo se pueden eliminar roles sin usuarios asignados."
            texto-confirmar="Eliminar rol"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
