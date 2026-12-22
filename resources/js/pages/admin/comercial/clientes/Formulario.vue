<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import {
    claseInput,
    claseSeccion,
    claseTituloSeccion,
} from '@/components/finanzas/estados';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    create,
    edit,
    index,
    show,
    store,
    update,
} from '@/routes/admin/comercial/clientes';
import type { BreadcrumbItem, OpcionSelector } from '@/types';

type ClienteEdicion = {
    id: number;
    nombre: string;
    tipo_persona: string;
    correo: string | null;
    telefono: string | null;
    rfc: string | null;
    razon_social: string | null;
    regimen_fiscal: string | null;
    codigo_postal_fiscal: string | null;
    uso_cfdi: string | null;
    notas: string | null;
    activo: boolean;
};

const props = defineProps<{
    cliente: ClienteEdicion | null;
    tiposPersona: OpcionSelector[];
}>();

defineOptions({
    layout: (p: { cliente: { id: number; nombre: string } | null }) => ({
        breadcrumbs: (p.cliente
            ? [
                  { title: 'Clientes', href: index() },
                  { title: p.cliente.nombre, href: show(p.cliente.id) },
                  { title: 'Editar', href: edit(p.cliente.id) },
              ]
            : [
                  { title: 'Clientes', href: index() },
                  { title: 'Nuevo cliente', href: create() },
              ]) satisfies BreadcrumbItem[],
    }),
});

const formulario = useForm({
    tipo_persona:
        props.cliente?.tipo_persona ?? props.tiposPersona[0]?.valor ?? '',
    nombre: props.cliente?.nombre ?? '',
    correo: props.cliente?.correo ?? '',
    telefono: props.cliente?.telefono ?? '',
    rfc: props.cliente?.rfc ?? '',
    razon_social: props.cliente?.razon_social ?? '',
    regimen_fiscal: props.cliente?.regimen_fiscal ?? '',
    codigo_postal_fiscal: props.cliente?.codigo_postal_fiscal ?? '',
    uso_cfdi: props.cliente?.uso_cfdi ?? '',
    notas: props.cliente?.notas ?? '',
    activo: props.cliente?.activo ?? true,
});

type CampoTexto =
    | 'nombre'
    | 'correo'
    | 'telefono'
    | 'rfc'
    | 'razon_social'
    | 'regimen_fiscal'
    | 'codigo_postal_fiscal'
    | 'uso_cfdi';

const campos: {
    clave: CampoTexto;
    etiqueta: string;
    requerido?: boolean;
    max: number;
}[] = [
    { clave: 'nombre', etiqueta: 'Nombre', requerido: true, max: 160 },
    { clave: 'correo', etiqueta: 'Correo', max: 160 },
    { clave: 'telefono', etiqueta: 'Teléfono', max: 30 },
    { clave: 'rfc', etiqueta: 'RFC', max: 13 },
    { clave: 'razon_social', etiqueta: 'Razón social', max: 200 },
    { clave: 'regimen_fiscal', etiqueta: 'Régimen fiscal (clave)', max: 10 },
    { clave: 'codigo_postal_fiscal', etiqueta: 'Código postal fiscal', max: 5 },
    { clave: 'uso_cfdi', etiqueta: 'Uso de CFDI (clave)', max: 10 },
];

function guardar(): void {
    formulario.submit(props.cliente ? update(props.cliente.id) : store(), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="cliente ? `Editar ${cliente.nombre}` : 'Nuevo cliente'" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="cliente ? `Editar ${cliente.nombre}` : 'Nuevo cliente'"
        />

        <form
            class="flex max-w-4xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <section :class="claseSeccion" aria-labelledby="seccion-datos">
                <h2 id="seccion-datos" :class="claseTituloSeccion">
                    Datos del cliente
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Tipo de persona"
                        :error="formulario.errors.tipo_persona"
                        requerido
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="formulario.tipo_persona"
                            :opciones="tiposPersona"
                            etiqueta="Tipo de persona"
                            texto-todos="Selecciona…"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-for="campo in campos"
                        :key="campo.clave"
                        v-slot="{ id, invalido, describedBy }"
                        :etiqueta="campo.etiqueta"
                        :error="formulario.errors[campo.clave]"
                        :requerido="campo.requerido"
                        :opcional="!campo.requerido"
                    >
                        <Input
                            :id="id"
                            v-model="formulario[campo.clave]"
                            :maxlength="campo.max"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Notas"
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
                    <label class="flex items-center gap-2 text-compacto">
                        <Checkbox v-model="formulario.activo" />
                        Cliente activo
                    </label>
                </div>
            </section>
            <div class="flex justify-end">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    Guardar
                </Button>
            </div>
        </form>
    </div>
</template>
