<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Copy, ShieldAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    create,
    duplicar,
    edit,
    index,
    store,
    update,
} from '@/routes/admin/roles';
import type { BreadcrumbItem } from '@/types';

type RolDetalle = {
    id: number;
    nombre: string;
    etiqueta: string;
    descripcion: string | null;
    es_sistema: boolean;
    usuarios: number;
    permisos: string[];
};

type PermisoCatalogo = {
    nombre: string;
    descripcion: string;
    sensible: boolean;
};

type GrupoCatalogo = {
    modulo: string;
    etiqueta: string;
    permisos: PermisoCatalogo[];
};

const props = withDefaults(
    defineProps<{
        rol: RolDetalle | null;
        catalogo: GrupoCatalogo[];
        soloLectura: boolean;
        puedeDuplicar?: boolean;
        permisosOtorgables?: string[];
    }>(),
    {
        puedeDuplicar: false,
        permisosOtorgables: () => [],
    },
);

defineOptions({
    layout: (paginaProps: {
        rol?: { id: number; etiqueta: string } | null;
    }) => ({
        breadcrumbs: [
            { title: 'Roles', href: index() },
            paginaProps.rol
                ? {
                      title: paginaProps.rol.etiqueta,
                      href: edit(paginaProps.rol.id),
                  }
                : { title: 'Nuevo rol', href: create() },
        ] satisfies BreadcrumbItem[],
    }),
});

const esEdicion = computed(() => props.rol !== null);
const titulo = computed(() => props.rol?.etiqueta ?? 'Nuevo rol');

const page = usePage();
const errorRol = computed(
    () => (page.props.errors as Record<string, string | undefined>).rol,
);

const formulario = useForm({
    etiqueta: props.rol?.etiqueta ?? '',
    descripcion: props.rol?.descripcion ?? '',
    permisos: [...(props.rol?.permisos ?? [])],
});

const seleccionados = computed(() => new Set(formulario.permisos));
const totalPermisos = computed(() =>
    props.catalogo.reduce((total, grupo) => total + grupo.permisos.length, 0),
);

function estadoModulo(grupo: GrupoCatalogo): boolean | 'indeterminate' {
    const marcados = grupo.permisos.filter((permiso) =>
        seleccionados.value.has(permiso.nombre),
    ).length;

    if (marcados === 0) {
        return false;
    }

    return marcados === grupo.permisos.length ? true : 'indeterminate';
}

const otorgables = computed(() => new Set(props.permisosOtorgables));
const concedidosOriginalmente = new Set(props.rol?.permisos ?? []);

function estaBloqueado(nombre: string): boolean {
    return (
        !otorgables.value.has(nombre) && !concedidosOriginalmente.has(nombre)
    );
}

const hayBloqueados = computed(
    () =>
        !props.soloLectura &&
        props.catalogo.some((grupo) =>
            grupo.permisos.some((permiso) => estaBloqueado(permiso.nombre)),
        ),
);

function seleccionablesDe(grupo: GrupoCatalogo): string[] {
    return grupo.permisos
        .map((permiso) => permiso.nombre)
        .filter((nombre) => !estaBloqueado(nombre));
}

function marcadosEnModulo(grupo: GrupoCatalogo): number {
    return grupo.permisos.filter((permiso) =>
        seleccionados.value.has(permiso.nombre),
    ).length;
}

function alternarPermiso(
    nombre: string,
    marcado: boolean | 'indeterminate',
): void {
    formulario.permisos =
        marcado === true
            ? [...new Set([...formulario.permisos, nombre])]
            : formulario.permisos.filter((permiso) => permiso !== nombre);
}

function alternarModulo(grupo: GrupoCatalogo): void {
    const nombres = grupo.permisos.map((permiso) => permiso.nombre);
    const seleccionables = seleccionablesDe(grupo);
    const todosMarcados = seleccionables.every((nombre) =>
        seleccionados.value.has(nombre),
    );

    formulario.permisos = todosMarcados
        ? formulario.permisos.filter((permiso) => !nombres.includes(permiso))
        : [...new Set([...formulario.permisos, ...seleccionables])];
}

function guardar(): void {
    if (props.soloLectura) {
        return;
    }

    if (props.rol) {
        formulario.submit(update(props.rol.id), { preserveScroll: true });

        return;
    }

    formulario.submit(store());
}

const duplicando = ref(false);

function duplicarRol(): void {
    if (!props.rol) {
        return;
    }

    router.visit(duplicar(props.rol.id), {
        onStart: () => {
            duplicando.value = true;
        },
        onFinish: () => {
            duplicando.value = false;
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
                    ? 'Nombre, descripción y permisos del rol.'
                    : 'Define un rol y elige sus permisos del catálogo.'
            "
        >
            <template v-if="rol && puedeDuplicar" #acciones>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="duplicando"
                    @click="duplicarRol"
                >
                    <Spinner v-if="duplicando" />
                    <Copy v-else />
                    Duplicar
                </Button>
            </template>
        </PageHeader>

        <form
            class="flex max-w-4xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <Aviso v-if="errorRol" tono="peligro">{{ errorRol }}</Aviso>

            <Aviso
                v-if="soloLectura && rol?.es_sistema"
                titulo="Rol del sistema"
            >
                Los roles del sistema vienen definidos con la aplicación y no se
                pueden modificar desde aquí.
                <template v-if="puedeDuplicar">
                    Si necesitas una variante, duplícalo y ajusta la copia.
                </template>
            </Aviso>
            <Aviso v-else-if="soloLectura" titulo="Solo lectura">
                No tienes permiso para modificar este rol.
            </Aviso>

            <section
                class="rounded-md border bg-surface"
                aria-labelledby="seccion-rol"
            >
                <div
                    class="flex items-center justify-between border-b px-4 py-2.5"
                >
                    <h2 id="seccion-rol" class="text-compacto font-medium">
                        Datos del rol
                    </h2>
                    <span
                        v-if="rol"
                        class="text-xs text-muted-foreground"
                        data-numerico
                        >{{ rol.usuarios }}
                        {{ rol.usuarios === 1 ? 'usuario' : 'usuarios' }}</span
                    >
                </div>
                <div class="grid gap-4 p-4">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre del rol"
                        :error="formulario.errors.etiqueta"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.etiqueta"
                            name="etiqueta"
                            maxlength="100"
                            required
                            :disabled="soloLectura"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 max-w-md md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Descripción"
                        :error="formulario.errors.descripcion"
                        opcional
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.descripcion"
                            name="descripcion"
                            rows="2"
                            maxlength="255"
                            :disabled="soloLectura"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                </div>
            </section>

            <section
                aria-labelledby="seccion-permisos"
                class="flex flex-col gap-3"
            >
                <div class="flex items-end justify-between gap-2">
                    <div>
                        <h2
                            id="seccion-permisos"
                            class="text-compacto font-medium"
                        >
                            Permisos
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Los marcados como
                            <span
                                class="inline-flex items-center gap-0.5 text-warning-foreground"
                                ><ShieldAlert class="size-3" />sensibles</span
                            >
                            dan acceso a operaciones delicadas; asígnalos con
                            cuidado.
                        </p>
                    </div>
                    <span
                        class="shrink-0 text-xs text-muted-foreground"
                        data-numerico
                        >{{ formulario.permisos.length }} de
                        {{ totalPermisos }}</span
                    >
                </div>
                <Aviso v-if="hayBloqueados" tono="info">
                    Solo puedes otorgar permisos que tú mismo tienes. Los demás
                    aparecen deshabilitados; si el rol ya los tiene, puedes
                    quitarlos.
                </Aviso>
                <InputError :message="formulario.errors.permisos" />

                <fieldset
                    v-for="grupo in catalogo"
                    :key="grupo.modulo"
                    class="rounded-md border bg-surface"
                    :disabled="soloLectura"
                >
                    <legend class="sr-only">{{ grupo.etiqueta }}</legend>
                    <div
                        class="flex items-center justify-between gap-3 border-b bg-surface-sunken px-4 py-2"
                    >
                        <label
                            class="flex items-center gap-3 text-compacto font-medium"
                            :class="soloLectura ? '' : 'cursor-pointer'"
                        >
                            <Checkbox
                                :model-value="estadoModulo(grupo)"
                                :disabled="
                                    soloLectura ||
                                    seleccionablesDe(grupo).length === 0
                                "
                                :aria-label="`Seleccionar todos los permisos de ${grupo.etiqueta}`"
                                @update:model-value="alternarModulo(grupo)"
                            />
                            {{ grupo.etiqueta }}
                        </label>
                        <span
                            class="text-xs text-muted-foreground"
                            data-numerico
                            >{{ marcadosEnModulo(grupo) }} /
                            {{ grupo.permisos.length }}</span
                        >
                    </div>
                    <div class="divide-y">
                        <label
                            v-for="permiso in grupo.permisos"
                            :key="permiso.nombre"
                            class="flex items-start gap-3 px-4 py-2"
                            :class="
                                soloLectura
                                    ? ''
                                    : estaBloqueado(permiso.nombre)
                                      ? 'text-muted-foreground'
                                      : 'cursor-pointer hover:bg-accent/50'
                            "
                        >
                            <Checkbox
                                :model-value="seleccionados.has(permiso.nombre)"
                                :disabled="
                                    soloLectura || estaBloqueado(permiso.nombre)
                                "
                                class="mt-0.5"
                                @update:model-value="
                                    (marcado) =>
                                        alternarPermiso(permiso.nombre, marcado)
                                "
                            />
                            <span class="min-w-0 flex-1">
                                <span
                                    class="flex flex-wrap items-center gap-x-2 text-compacto"
                                >
                                    {{ permiso.descripcion }}
                                    <span
                                        v-if="permiso.sensible"
                                        class="inline-flex items-center gap-0.5 text-2xs text-warning-foreground"
                                        ><ShieldAlert
                                            class="size-3"
                                            aria-hidden="true"
                                        />Sensible</span
                                    >
                                </span>
                                <code
                                    class="block font-mono text-2xs text-muted-foreground"
                                    >{{ permiso.nombre }}</code
                                >
                                <span
                                    v-if="
                                        !soloLectura &&
                                        estaBloqueado(permiso.nombre)
                                    "
                                    class="block text-2xs text-muted-foreground"
                                    >No puedes otorgar permisos que no
                                    tienes.</span
                                >
                            </span>
                        </label>
                    </div>
                </fieldset>
            </section>

            <div class="flex items-center gap-2">
                <Button
                    v-if="!soloLectura"
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    {{ esEdicion ? 'Guardar cambios' : 'Crear rol' }}
                </Button>
                <Button as-child variant="ghost" size="sm">
                    <Link :href="index()">{{
                        soloLectura ? 'Volver a roles' : 'Cancelar'
                    }}</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
