<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { edit, index, update } from '@/routes/admin/configuracion';
import type { BreadcrumbItem } from '@/types';

type CampoConfiguracion = {
    clave: string;
    etiqueta: string;
    ayuda: string | null;
    cifrado: boolean;
    multilinea: boolean;
    valor: string | number | null;
    configurado: boolean;
};

const props = defineProps<{
    grupo: string;
    titulo: string;
    campos: CampoConfiguracion[];
    puedeEditar: boolean;
}>();

defineOptions({
    layout: (paginaProps: { grupo: string; titulo: string }) => ({
        breadcrumbs: [
            { title: 'Configuración', href: index() },
            { title: paginaProps.titulo, href: edit(paginaProps.grupo) },
        ] satisfies BreadcrumbItem[],
    }),
});

const formulario = useForm<Record<string, string>>(
    Object.fromEntries(
        props.campos.map((campo) => [
            campo.clave,
            campo.cifrado ? '' : String(campo.valor ?? ''),
        ]),
    ),
);

const descripciones: Record<string, string> = {
    empresa:
        'Datos generales que el sistema usa en documentos, correos y la tienda.',
    auditoria: 'Política de conservación de la bitácora de auditoría.',
};

const descripcion = computed(() => descripciones[props.grupo]);

const clavesCifradas = computed(
    () =>
        new Set(
            props.campos
                .filter((campo) => campo.cifrado)
                .map((campo) => campo.clave),
        ),
);

function placeholderCampo(campo: CampoConfiguracion): string | undefined {
    if (campo.cifrado && campo.configurado) {
        return 'Configurado — deja vacío para conservar';
    }

    return undefined;
}

function guardar(): void {
    if (!props.puedeEditar) {
        return;
    }

    formulario
        .transform((datos) =>
            Object.fromEntries(
                Object.entries(datos).filter(
                    ([clave, valor]) =>
                        !(clavesCifradas.value.has(clave) && valor === ''),
                ),
            ),
        )
        .submit(update(props.grupo), {
            preserveScroll: true,
            onSuccess: () => {
                const secretosVacios = Object.fromEntries(
                    [...clavesCifradas.value].map((clave) => [clave, '']),
                );

                formulario.defaults({
                    ...formulario.data(),
                    ...secretosVacios,
                });
                formulario.reset(...clavesCifradas.value);
            },
        });
}

function descartar(): void {
    formulario.reset();
    formulario.clearErrors();
}
</script>

<template>
    <Head :title="titulo" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="titulo" :descripcion="descripcion" />

        <form
            class="flex max-w-3xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <Aviso v-if="!puedeEditar" titulo="Solo lectura">
                Puedes consultar estos datos, pero no tienes permiso para
                modificarlos.
            </Aviso>

            <section
                class="rounded-md border bg-surface"
                aria-labelledby="seccion-campos"
            >
                <h2
                    id="seccion-campos"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    {{ titulo }}
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <CampoFormulario
                        v-for="campo in campos"
                        :key="campo.clave"
                        v-slot="{ id, invalido, describedBy }"
                        :etiqueta="campo.etiqueta"
                        :ayuda="campo.ayuda ?? undefined"
                        :error="formulario.errors[campo.clave]"
                        :class="campo.multilinea ? 'sm:col-span-2' : ''"
                    >
                        <Textarea
                            v-if="campo.multilinea && !campo.cifrado"
                            :id="id"
                            v-model="formulario[campo.clave]"
                            :name="campo.clave"
                            rows="3"
                            :readonly="!puedeEditar"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="read-only:bg-surface-sunken read-only:text-muted-foreground md:text-compacto"
                        />
                        <Input
                            v-else
                            :id="id"
                            v-model="formulario[campo.clave]"
                            :name="campo.clave"
                            :type="campo.cifrado ? 'password' : 'text'"
                            :autocomplete="
                                campo.cifrado ? 'new-password' : 'off'
                            "
                            :placeholder="placeholderCampo(campo)"
                            :readonly="!puedeEditar"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 read-only:bg-surface-sunken read-only:text-muted-foreground md:text-compacto"
                        />
                    </CampoFormulario>
                </div>
            </section>

            <div v-if="puedeEditar" class="flex flex-wrap items-center gap-3">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing || !formulario.isDirty"
                >
                    <Spinner v-if="formulario.processing" />
                    Guardar cambios
                </Button>
                <Button
                    v-if="formulario.isDirty"
                    type="button"
                    variant="ghost"
                    size="sm"
                    :disabled="formulario.processing"
                    @click="descartar"
                >
                    Descartar
                </Button>
                <span
                    v-if="formulario.isDirty"
                    class="inline-flex items-center gap-1.5 text-xs text-warning-foreground"
                    role="status"
                >
                    <span
                        class="size-1.5 rounded-full bg-warning"
                        aria-hidden="true"
                    />
                    Cambios sin guardar
                </span>
            </div>
        </form>
    </div>
</template>
