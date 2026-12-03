<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { LogOut, Monitor } from '@lucide/vue';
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
    estado,
    index,
    roles as rutaRoles,
    sesiones as rutaSesiones,
    show,
    update,
} from '@/routes/admin/usuarios';
import type { BreadcrumbItem } from '@/types';

type UsuarioDetalle = {
    id: number;
    nombre: string;
    correo: string;
    activo: boolean;
    correo_verificado: boolean;
    dos_factores: boolean;
    roles: string[];
    ultimo_acceso: string | null;
    creado: string | null;
    es_actual: boolean;
};

type OpcionRol = {
    nombre: string;
    etiqueta: string;
    descripcion: string | null;
};

type Sesion = {
    dispositivo: string;
    direccion_ip: string | null;
    ultima_actividad: string | null;
    actual: boolean;
};

type PermisosDetalle = {
    editar: boolean;
    asignarRoles: boolean;
    cambiarEstado: boolean;
    cerrarSesiones: boolean;
};

const props = defineProps<{
    usuario: UsuarioDetalle;
    roles: OpcionRol[];
    sesiones: Sesion[];
    permisos: PermisosDetalle;
}>();

defineOptions({
    layout: (paginaProps: { usuario: { id: number; nombre: string } }) => ({
        breadcrumbs: [
            { title: 'Usuarios', href: index() },
            {
                title: paginaProps.usuario.nombre,
                href: show(paginaProps.usuario.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

const etiquetasRoles = computed(() => {
    const porNombre = new Map(
        props.roles.map((rol) => [rol.nombre, rol.etiqueta]),
    );

    return props.usuario.roles.map((nombre) => porNombre.get(nombre) ?? nombre);
});

const formularioDatos = useForm({
    name: props.usuario.nombre,
    email: props.usuario.correo,
});

function guardarDatos(): void {
    formularioDatos.submit(update(props.usuario.id), { preserveScroll: true });
}

const formularioRoles = useForm({
    roles: [...props.usuario.roles],
});

function alternarRol(nombre: string, marcado: boolean | 'indeterminate'): void {
    formularioRoles.roles =
        marcado === true
            ? [...new Set([...formularioRoles.roles, nombre])]
            : formularioRoles.roles.filter((rol) => rol !== nombre);
}

function guardarRoles(): void {
    formularioRoles.submit(rutaRoles(props.usuario.id), {
        preserveScroll: true,
    });
}

const dialogoEstadoAbierto = ref(false);
const desactivando = computed(() => props.usuario.activo);
const formularioEstado = useForm({
    activo: false,
    motivo: '',
});

function abrirDialogoEstado(): void {
    formularioEstado.reset();
    formularioEstado.clearErrors();
    formularioEstado.activo = !desactivando.value;
    dialogoEstadoAbierto.value = true;
}

function confirmarCambioEstado(): void {
    formularioEstado.submit(estado(props.usuario.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoEstadoAbierto.value = false;
            formularioEstado.reset();
        },
    });
}

const dialogoSesionesAbierto = ref(false);
const formularioSesiones = useForm({
    motivo: '',
});

function abrirDialogoSesiones(): void {
    formularioSesiones.reset();
    formularioSesiones.clearErrors();
    dialogoSesionesAbierto.value = true;
}

function confirmarCierreSesiones(): void {
    formularioSesiones
        .transform((datos) => (datos.motivo.trim() === '' ? {} : datos))
        .submit(rutaSesiones(props.usuario.id), {
            preserveScroll: true,
            onSuccess: () => {
                dialogoSesionesAbierto.value = false;
                formularioSesiones.reset();
            },
        });
}

const claseSeccion = 'rounded-md border bg-surface';
const claseTituloSeccion = 'text-compacto font-medium';
</script>

<template>
    <Head :title="usuario.nombre" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="usuario.nombre" :descripcion="usuario.correo">
            <template #default>
                <p
                    v-if="usuario.es_actual"
                    class="text-xs text-muted-foreground"
                >
                    Esta es tu cuenta.
                </p>
            </template>
        </PageHeader>

        <div
            class="grid gap-6 px-4 py-6 md:px-6 lg:grid-cols-[minmax(0,1fr)_18rem]"
        >
            <div class="flex max-w-2xl min-w-0 flex-col gap-6">
                <section :class="claseSeccion" aria-labelledby="seccion-datos">
                    <div class="border-b px-4 py-2.5">
                        <h2 id="seccion-datos" :class="claseTituloSeccion">
                            Datos generales
                        </h2>
                    </div>
                    <form
                        v-if="permisos.editar"
                        class="flex flex-col gap-4 p-4"
                        novalidate
                        @submit.prevent="guardarDatos"
                    >
                        <div class="grid gap-4 sm:grid-cols-2">
                            <CampoFormulario
                                v-slot="{ id, invalido, describedBy }"
                                etiqueta="Nombre"
                                :error="formularioDatos.errors.name"
                                requerido
                            >
                                <Input
                                    :id="id"
                                    v-model="formularioDatos.name"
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
                                :error="formularioDatos.errors.email"
                                requerido
                            >
                                <Input
                                    :id="id"
                                    v-model="formularioDatos.email"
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
                        <div>
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="
                                    formularioDatos.processing ||
                                    !formularioDatos.isDirty
                                "
                            >
                                <Spinner v-if="formularioDatos.processing" />
                                Guardar datos
                            </Button>
                        </div>
                    </form>
                    <dl
                        v-else
                        class="grid gap-3 p-4 text-compacto sm:grid-cols-2"
                    >
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Nombre
                            </dt>
                            <dd>{{ usuario.nombre }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Correo electrónico
                            </dt>
                            <dd class="break-all">{{ usuario.correo }}</dd>
                        </div>
                    </dl>
                </section>

                <section :class="claseSeccion" aria-labelledby="seccion-roles">
                    <div class="border-b px-4 py-2.5">
                        <h2 id="seccion-roles" :class="claseTituloSeccion">
                            Roles
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Los permisos del usuario son la suma de los permisos
                            de sus roles.
                        </p>
                    </div>
                    <form
                        v-if="permisos.asignarRoles"
                        novalidate
                        @submit.prevent="guardarRoles"
                    >
                        <fieldset class="divide-y">
                            <legend class="sr-only">Roles asignados</legend>
                            <label
                                v-for="rol in roles"
                                :key="rol.nombre"
                                class="flex cursor-pointer items-start gap-3 px-4 py-2.5 hover:bg-accent/50"
                            >
                                <Checkbox
                                    :model-value="
                                        formularioRoles.roles.includes(
                                            rol.nombre,
                                        )
                                    "
                                    class="mt-0.5"
                                    @update:model-value="
                                        (marcado) =>
                                            alternarRol(rol.nombre, marcado)
                                    "
                                />
                                <span class="min-w-0">
                                    <span
                                        class="block text-compacto font-medium"
                                        >{{ rol.etiqueta }}</span
                                    >
                                    <span
                                        v-if="rol.descripcion"
                                        class="block text-xs text-muted-foreground"
                                        >{{ rol.descripcion }}</span
                                    >
                                </span>
                            </label>
                        </fieldset>
                        <div class="flex flex-col gap-2 border-t p-4">
                            <InputError
                                :message="formularioRoles.errors.roles"
                            />
                            <div>
                                <Button
                                    type="submit"
                                    size="sm"
                                    :disabled="
                                        formularioRoles.processing ||
                                        !formularioRoles.isDirty
                                    "
                                >
                                    <Spinner
                                        v-if="formularioRoles.processing"
                                    />
                                    Guardar roles
                                </Button>
                            </div>
                        </div>
                    </form>
                    <div v-else class="p-4 text-compacto">
                        <p
                            v-if="etiquetasRoles.length === 0"
                            class="text-muted-foreground"
                        >
                            Sin roles asignados.
                        </p>
                        <ul v-else class="flex flex-col gap-1">
                            <li
                                v-for="etiqueta in etiquetasRoles"
                                :key="etiqueta"
                            >
                                {{ etiqueta }}
                            </li>
                        </ul>
                        <p
                            v-if="usuario.es_actual"
                            class="mt-3 text-xs text-muted-foreground"
                        >
                            No puedes cambiar tus propios roles.
                        </p>
                    </div>
                </section>

                <section
                    v-if="permisos.cerrarSesiones"
                    :class="claseSeccion"
                    aria-labelledby="seccion-sesiones"
                >
                    <div
                        class="flex items-center justify-between gap-3 border-b px-4 py-2.5"
                    >
                        <h2 id="seccion-sesiones" :class="claseTituloSeccion">
                            Sesiones activas
                        </h2>
                        <Button
                            v-if="sesiones.length > 0"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="h-7"
                            @click="abrirDialogoSesiones"
                        >
                            <LogOut />
                            Cerrar todas las sesiones
                        </Button>
                    </div>
                    <ul v-if="sesiones.length > 0" class="divide-y">
                        <li
                            v-for="(sesion, indice) in sesiones"
                            :key="indice"
                            class="flex items-start gap-3 px-4 py-2.5 text-compacto"
                        >
                            <Monitor
                                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <div class="min-w-0 flex-1">
                                <p class="truncate" :title="sesion.dispositivo">
                                    {{ sesion.dispositivo }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    <span class="font-mono">{{
                                        sesion.direccion_ip ?? 'IP desconocida'
                                    }}</span>
                                    ·
                                    <span data-numerico>{{
                                        sesion.ultima_actividad ??
                                        'Sin actividad registrada'
                                    }}</span>
                                </p>
                            </div>
                            <IndicadorEstado
                                v-if="sesion.actual"
                                etiqueta="Esta sesión"
                                tono="info"
                            />
                        </li>
                    </ul>
                    <p
                        v-else
                        class="px-4 py-3 text-compacto text-muted-foreground"
                    >
                        No hay sesiones activas registradas.
                    </p>
                </section>
            </div>

            <aside class="flex flex-col gap-4">
                <section :class="claseSeccion" aria-labelledby="seccion-acceso">
                    <h2
                        id="seccion-acceso"
                        class="border-b px-4 py-2.5"
                        :class="claseTituloSeccion"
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
                            <dt class="text-muted-foreground">Correo</dt>
                            <dd>
                                <IndicadorEstado
                                    :etiqueta="
                                        usuario.correo_verificado
                                            ? 'Verificado'
                                            : 'Sin verificar'
                                    "
                                    :tono="
                                        usuario.correo_verificado
                                            ? 'exito'
                                            : 'advertencia'
                                    "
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
                    <div v-if="permisos.cambiarEstado" class="border-t p-4">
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

        <DialogoConfirmacion
            v-model:open="dialogoSesionesAbierto"
            titulo="¿Cerrar todas las sesiones?"
            descripcion="El usuario tendrá que iniciar sesión de nuevo en todos sus dispositivos. La acción queda registrada en la auditoría."
            texto-confirmar="Cerrar sesiones"
            tono="peligro"
            :procesando="formularioSesiones.processing"
            @confirmar="confirmarCierreSesiones"
        >
            <Aviso v-if="usuario.es_actual" tono="advertencia">
                Es tu propia cuenta: también se cerrará esta sesión.
            </Aviso>
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Motivo"
                :error="formularioSesiones.errors.motivo"
                opcional
            >
                <Textarea
                    :id="id"
                    v-model="formularioSesiones.motivo"
                    name="motivo"
                    rows="2"
                    maxlength="500"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    class="md:text-compacto"
                />
            </CampoFormulario>
        </DialogoConfirmacion>
    </div>
</template>
