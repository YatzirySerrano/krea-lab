<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    create,
    edit,
    estado,
    index,
    store,
    update,
} from '@/routes/admin/usuarios';
import type { BreadcrumbItem } from '@/types';

type UsuarioDetalle = {
    id: number;
    nombre: string;
    correo: string;
    activo: boolean;
    dos_factores: boolean;
    roles: string[];
    ultimo_acceso: string | null;
    creado: string | null;
};

type OpcionRol = {
    nombre: string;
    etiqueta: string;
    descripcion: string | null;
};

const props = withDefaults(
    defineProps<{
        usuario: UsuarioDetalle | null;
        roles: OpcionRol[];
        puedeAsignarRoles: boolean;
        puedeCambiarEstado?: boolean;
    }>(),
    {
        puedeCambiarEstado: false,
    },
);

defineOptions({
    layout: (paginaProps: { usuario?: { id: number } | null }) => ({
        breadcrumbs: [
            { title: 'Usuarios', href: index() },
            paginaProps.usuario
                ? {
                      title: 'Editar usuario',
                      href: edit(paginaProps.usuario.id),
                  }
                : { title: 'Nuevo usuario', href: create() },
        ] satisfies BreadcrumbItem[],
    }),
});

const esEdicion = computed(() => props.usuario !== null);
const titulo = computed(() =>
    props.usuario ? props.usuario.nombre : 'Nuevo usuario',
);

const formulario = useForm({
    name: props.usuario?.nombre ?? '',
    email: props.usuario?.correo ?? '',
    roles: [...(props.usuario?.roles ?? [])],
});

function rolSeleccionado(nombre: string): boolean {
    return formulario.roles.includes(nombre);
}

function alternarRol(nombre: string, marcado: boolean | 'indeterminate'): void {
    formulario.roles =
        marcado === true
            ? [...new Set([...formulario.roles, nombre])]
            : formulario.roles.filter((rol) => rol !== nombre);
}

function guardar(): void {
    if (props.usuario) {
        formulario
            .transform((datos) =>
                props.puedeAsignarRoles
                    ? datos
                    : { name: datos.name, email: datos.email },
            )
            .submit(update(props.usuario.id), { preserveScroll: true });

        return;
    }

    formulario.submit(store());
}

const dialogoEstadoAbierto = ref(false);
const formularioEstado = useForm({
    activo: false,
    motivo: '',
});

const desactivando = computed(() => props.usuario?.activo === true);

function abrirDialogoEstado(): void {
    formularioEstado.reset();
    formularioEstado.clearErrors();
    formularioEstado.activo = !desactivando.value;
    dialogoEstadoAbierto.value = true;
}

function confirmarCambioEstado(): void {
    if (!props.usuario) {
        return;
    }

    formularioEstado.submit(estado(props.usuario.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoEstadoAbierto.value = false;
            formularioEstado.reset();
        },
    });
}
</script>

<template>
    <Head :title="titulo" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="titulo"
            :descripcion="
                esEdicion
                    ? 'Datos de la cuenta, roles asignados y estado de acceso.'
                    : 'Crea una cuenta con acceso al ERP.'
            "
        />

        <div
            class="grid gap-6 px-4 py-6 md:px-6 lg:grid-cols-[minmax(0,1fr)_18rem]"
        >
            <form
                class="flex max-w-2xl flex-col gap-6"
                novalidate
                @submit.prevent="guardar"
            >
                <Aviso v-if="!esEdicion" titulo="Sin contraseña inicial">
                    Al guardar, se enviará al correo indicado un enlace para que
                    la persona establezca su contraseña. Deberá configurar la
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
                                autocomplete="name"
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
                                autocomplete="email"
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
                        <h2
                            id="seccion-roles"
                            class="text-compacto font-medium"
                        >
                            Roles
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Los permisos del usuario son la suma de los permisos
                            de sus roles.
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
                                :model-value="rolSeleccionado(rol.nombre)"
                                :value="rol.nombre"
                                class="mt-0.5"
                                @update:model-value="
                                    (marcado) =>
                                        alternarRol(rol.nombre, marcado)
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

                <div class="flex items-center gap-2">
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        {{ esEdicion ? 'Guardar cambios' : 'Crear usuario' }}
                    </Button>
                    <Button as-child variant="ghost" size="sm">
                        <Link :href="index()">Cancelar</Link>
                    </Button>
                </div>
            </form>

            <aside v-if="usuario" class="flex flex-col gap-4">
                <section
                    class="rounded-md border bg-surface"
                    aria-labelledby="seccion-acceso"
                >
                    <h2
                        id="seccion-acceso"
                        class="border-b px-4 py-2.5 text-compacto font-medium"
                    >
                        Acceso
                    </h2>
                    <dl class="grid gap-3 p-4 text-compacto">
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-muted-foreground">Estado</dt>
                            <dd>
                                <IndicadorEstado
                                    :etiqueta="
                                        usuario.activo ? 'Activo' : 'Inactivo'
                                    "
                                    :tono="usuario.activo ? 'exito' : 'neutro'"
                                />
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-muted-foreground">
                                Verificación en dos pasos
                            </dt>
                            <dd>
                                <IndicadorEstado
                                    :etiqueta="
                                        usuario.dos_factores
                                            ? 'Activa'
                                            : 'Pendiente'
                                    "
                                    :tono="
                                        usuario.dos_factores
                                            ? 'exito'
                                            : 'advertencia'
                                    "
                                />
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-muted-foreground">Último acceso</dt>
                            <dd data-numerico>
                                {{ usuario.ultimo_acceso ?? 'Nunca' }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-muted-foreground">Creado</dt>
                            <dd data-numerico>{{ usuario.creado ?? '—' }}</dd>
                        </div>
                    </dl>
                    <div v-if="puedeCambiarEstado" class="border-t p-4">
                        <Button
                            type="button"
                            size="sm"
                            class="w-full"
                            :variant="desactivando ? 'outline' : 'default'"
                            :class="
                                desactivando
                                    ? 'border-danger/40 text-danger-foreground hover:bg-danger-subtle'
                                    : ''
                            "
                            @click="abrirDialogoEstado"
                        >
                            {{
                                desactivando
                                    ? 'Desactivar usuario'
                                    : 'Activar usuario'
                            }}
                        </Button>
                        <p class="mt-2 text-xs text-muted-foreground">
                            {{
                                desactivando
                                    ? 'Al desactivarlo se cierran sus sesiones y no podrá entrar.'
                                    : 'Al activarlo podrá volver a iniciar sesión.'
                            }}
                        </p>
                    </div>
                </section>
            </aside>
        </div>

        <DialogoConfirmacion
            v-if="usuario"
            v-model:open="dialogoEstadoAbierto"
            :titulo="
                desactivando
                    ? `¿Desactivar a ${usuario.nombre}?`
                    : `¿Activar a ${usuario.nombre}?`
            "
            :descripcion="
                desactivando
                    ? 'Se cerrarán sus sesiones abiertas y no podrá entrar hasta que se reactive. El motivo queda registrado en la auditoría.'
                    : 'Podrá volver a iniciar sesión con su contraseña actual.'
            "
            :texto-confirmar="desactivando ? 'Desactivar' : 'Activar'"
            :tono="desactivando ? 'peligro' : 'neutro'"
            :procesando="formularioEstado.processing"
            @confirmar="confirmarCambioEstado"
        >
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Motivo"
                :error="formularioEstado.errors.motivo"
                :requerido="desactivando"
                :opcional="!desactivando"
            >
                <Textarea
                    :id="id"
                    v-model="formularioEstado.motivo"
                    name="motivo"
                    rows="3"
                    maxlength="500"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    class="md:text-compacto"
                />
            </CampoFormulario>
            <InputError :message="formularioEstado.errors.activo" />
        </DialogoConfirmacion>
    </div>
</template>
