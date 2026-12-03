<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import {
    create,
    edit,
    index,
    show,
    store,
    update,
} from '@/routes/admin/compras/proveedores';
import type { BreadcrumbItem } from '@/types';
import type { ProveedorDatos } from '@/types/compras';

const props = defineProps<{
    proveedor: ProveedorDatos | null;
}>();

defineOptions({
    layout: (paginaProps: {
        proveedor: { id: number; nombre_comercial: string } | null;
    }) => ({
        breadcrumbs: (paginaProps.proveedor
            ? [
                  { title: 'Proveedores', href: index() },
                  {
                      title: paginaProps.proveedor.nombre_comercial,
                      href: show(paginaProps.proveedor.id),
                  },
                  { title: 'Editar', href: edit(paginaProps.proveedor.id) },
              ]
            : [
                  { title: 'Proveedores', href: index() },
                  { title: 'Nuevo proveedor', href: create() },
              ]) satisfies BreadcrumbItem[],
    }),
});

const formulario = useForm({
    nombre_comercial: props.proveedor?.nombre_comercial ?? '',
    razon_social: props.proveedor?.razon_social ?? '',
    rfc: props.proveedor?.rfc ?? '',
    correo: props.proveedor?.correo ?? '',
    telefono: props.proveedor?.telefono ?? '',
    sitio_web: props.proveedor?.sitio_web ?? '',
    direccion: props.proveedor?.direccion ?? '',
    condiciones_comerciales: props.proveedor?.condiciones_comerciales ?? '',
    dias_credito:
        props.proveedor?.dias_credito === null ||
        props.proveedor?.dias_credito === undefined
            ? ''
            : String(props.proveedor.dias_credito),
    notas: props.proveedor?.notas ?? '',
    activo: props.proveedor?.activo ?? true,
});

function guardar(): void {
    formulario.submit(props.proveedor ? update(props.proveedor.id) : store(), {
        preserveScroll: true,
    });
}

const claseInput = 'h-8 md:text-compacto';
</script>

<template>
    <Head
        :title="
            proveedor
                ? `Editar ${proveedor.nombre_comercial}`
                : 'Nuevo proveedor'
        "
    />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="
                proveedor
                    ? `Editar ${proveedor.nombre_comercial}`
                    : 'Nuevo proveedor'
            "
        />

        <form
            class="flex max-w-3xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <section
                class="rounded-md border bg-surface"
                aria-labelledby="seccion-datos"
            >
                <h2
                    id="seccion-datos"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Datos del proveedor
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre comercial"
                        :error="formulario.errors.nombre_comercial"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.nombre_comercial"
                            maxlength="160"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Razón social"
                        :error="formulario.errors.razon_social"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.razon_social"
                            maxlength="200"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="RFC"
                        :error="formulario.errors.rfc"
                        ayuda="12 caracteres (persona moral) o 13 (persona física). Se guarda en mayúsculas."
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.rfc"
                            maxlength="15"
                            autocomplete="off"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'font-mono uppercase']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Días de crédito"
                        :error="formulario.errors.dias_credito"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.dias_credito"
                            inputmode="numeric"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Correo"
                        :error="formulario.errors.correo"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.correo"
                            type="email"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Teléfono"
                        :error="formulario.errors.telefono"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.telefono"
                            type="tel"
                            maxlength="30"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Sitio web"
                        :error="formulario.errors.sitio_web"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.sitio_web"
                            type="url"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Dirección"
                        :error="formulario.errors.direccion"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.direccion"
                            rows="2"
                            maxlength="500"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Condiciones comerciales"
                        :error="formulario.errors.condiciones_comerciales"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.condiciones_comerciales"
                            rows="3"
                            maxlength="2000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Notas internas"
                        :error="formulario.errors.notas"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.notas"
                            rows="2"
                            maxlength="2000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <label
                        class="flex items-center justify-between gap-3 text-compacto sm:col-span-2"
                    >
                        <span>
                            Activo
                            <span class="block text-xs text-muted-foreground"
                                >Un proveedor inactivo no aparece al crear
                                órdenes de compra.</span
                            >
                        </span>
                        <Switch v-model="formulario.activo" />
                    </label>
                </div>
            </section>

            <div class="flex gap-2">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    {{ proveedor ? 'Guardar cambios' : 'Crear proveedor' }}
                </Button>
                <Button as-child variant="outline" size="sm">
                    <Link :href="proveedor ? show(proveedor.id) : index()"
                        >Cancelar</Link
                    >
                </Button>
            </div>
        </form>
    </div>
</template>
