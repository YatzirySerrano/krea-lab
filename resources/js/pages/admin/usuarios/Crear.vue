<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { create, index, store } from '@/routes/admin/usuarios';

type OpcionRol = {
    nombre: string;
    etiqueta: string;
    descripcion: string | null;
};

const props = defineProps<{
    roles: OpcionRol[];
    puedeAsignarRoles: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Usuarios', href: index() },
            { title: 'Nuevo usuario', href: create() },
        ],
    },
});

const formulario = useForm({
    name: '',
    email: '',
    roles: [] as string[],
});

function alternarRol(nombre: string, marcado: boolean | 'indeterminate'): void {
    formulario.roles =
        marcado === true
            ? [...new Set([...formulario.roles, nombre])]
            : formulario.roles.filter((rol) => rol !== nombre);
}

function guardar(): void {
    formulario
        .transform((datos) =>
            props.puedeAsignarRoles
                ? datos
                : { name: datos.name, email: datos.email },
        )
        .submit(store());
}
</script>

<template>
    <Head title="Nuevo usuario" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Nuevo usuario"
            descripcion="Crea una cuenta con acceso al ERP."
        />

        <form
            class="flex max-w-2xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <Aviso titulo="Sin contraseña inicial">
                Al guardar, se enviará al correo indicado un enlace para que la
                persona establezca su contraseña. Deberá configurar la
                verificación en dos pasos antes de entrar al ERP.
            </Aviso>

            <section
                class="rounded-md border bg-surface"
                aria-labelledby="seccion-datos"
            >
                <h2
                    id="seccion-datos"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Datos generales
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre"
                        :error="formulario.errors.name"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.name"
                            name="name"
                            autocomplete="off"
                            required
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Correo electrónico"
                        :error="formulario.errors.email"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.email"
                            name="email"
                            type="email"
                            autocomplete="off"
                            required
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                </div>
            </section>

            <section
                v-if="puedeAsignarRoles"
                class="rounded-md border bg-surface"
                aria-labelledby="seccion-roles"
            >
                <div class="border-b px-4 py-2.5">
                    <h2 id="seccion-roles" class="text-compacto font-medium">
                        Roles
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Los permisos del usuario son la suma de los permisos de
                        sus roles.
                    </p>
                </div>
                <fieldset class="divide-y">
                    <legend class="sr-only">Roles asignados</legend>
                    <label
                        v-for="rol in roles"
                        :key="rol.nombre"
                        class="flex cursor-pointer items-start gap-3 px-4 py-2.5 hover:bg-accent/50"
                    >
                        <Checkbox
                            :model-value="formulario.roles.includes(rol.nombre)"
                            class="mt-0.5"
                            @update:model-value="
                                (marcado) => alternarRol(rol.nombre, marcado)
                            "
                        />
                        <span class="min-w-0">
                            <span class="block text-compacto font-medium">{{
                                rol.etiqueta
                            }}</span>
                            <span
                                v-if="rol.descripcion"
                                class="block text-xs text-muted-foreground"
                                >{{ rol.descripcion }}</span
                            >
                        </span>
                    </label>
                    <p
                        v-if="roles.length === 0"
                        class="px-4 py-3 text-compacto text-muted-foreground"
                    >
                        No hay roles disponibles.
                    </p>
                </fieldset>
                <InputError
                    class="px-4 pb-3"
                    :message="formulario.errors.roles"
                />
            </section>
            <Aviso v-else tono="advertencia" titulo="Sin asignación de roles">
                No tienes permiso para asignar roles. La cuenta se creará sin
                roles hasta que alguien con ese permiso los asigne.
            </Aviso>

            <div class="flex items-center gap-2">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    Crear usuario
                </Button>
                <Button as-child variant="ghost" size="sm">
                    <Link :href="index()">Cancelar</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
