<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { destroy, store, update } from '@/routes/cuenta/direcciones';

type Direccion = {
    id: number;
    etiqueta: string | null;
    destinatario: string;
    telefono: string | null;
    calle: string;
    numero_exterior: string;
    numero_interior: string | null;
    colonia: string;
    municipio: string;
    estado: string;
    codigo_postal: string;
    referencias: string | null;
    predeterminada: boolean;
};

/** Direcciones de entrega del cliente. */
defineProps<{ direcciones: Direccion[] }>();

const vacia = {
    etiqueta: '',
    destinatario: '',
    telefono: '',
    calle: '',
    numero_exterior: '',
    numero_interior: '',
    colonia: '',
    municipio: '',
    estado: '',
    codigo_postal: '',
    referencias: '',
    es_predeterminada: false,
};

const form = useForm({ ...vacia });
const editando = ref<number | null>(null);
const abierto = ref(false);

const campos = [
    {
        clave: 'etiqueta',
        etiqueta: 'Nombre de la dirección (opcional)',
        ancho: 'sm:col-span-2',
    },
    {
        clave: 'destinatario',
        etiqueta: 'Nombre de quien recibe',
        ancho: 'sm:col-span-2',
    },
    { clave: 'calle', etiqueta: 'Calle', ancho: 'sm:col-span-2' },
    { clave: 'numero_exterior', etiqueta: 'Número exterior', ancho: '' },
    {
        clave: 'numero_interior',
        etiqueta: 'Número interior (opcional)',
        ancho: '',
    },
    { clave: 'colonia', etiqueta: 'Colonia', ancho: '' },
    { clave: 'codigo_postal', etiqueta: 'Código postal', ancho: '' },
    { clave: 'municipio', etiqueta: 'Municipio o alcaldía', ancho: '' },
    { clave: 'estado', etiqueta: 'Estado', ancho: '' },
    { clave: 'telefono', etiqueta: 'Teléfono (opcional)', ancho: '' },
    {
        clave: 'referencias',
        etiqueta: 'Referencias (opcional)',
        ancho: 'sm:col-span-2',
    },
] as const;

function nueva(): void {
    editando.value = null;
    form.defaults({ ...vacia });
    form.reset();
    form.clearErrors();
    abierto.value = true;
}

function editar(direccion: Direccion): void {
    editando.value = direccion.id;
    form.defaults({
        etiqueta: direccion.etiqueta ?? '',
        destinatario: direccion.destinatario,
        telefono: direccion.telefono ?? '',
        calle: direccion.calle,
        numero_exterior: direccion.numero_exterior,
        numero_interior: direccion.numero_interior ?? '',
        colonia: direccion.colonia,
        municipio: direccion.municipio,
        estado: direccion.estado,
        codigo_postal: direccion.codigo_postal,
        referencias: direccion.referencias ?? '',
        es_predeterminada: direccion.predeterminada,
    });
    form.reset();
    form.clearErrors();
    abierto.value = true;
}

function guardar(): void {
    const opciones = {
        preserveScroll: true,
        onSuccess: () => {
            abierto.value = false;
        },
    };

    if (editando.value === null) {
        form.post(store().url, opciones);
    } else {
        form.put(update(editando.value).url, opciones);
    }
}

function eliminar(direccion: Direccion): void {
    if (window.confirm('¿Eliminar esta dirección?')) {
        router.delete(destroy(direccion.id).url, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Mis direcciones" />

    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="font-display text-3xl font-semibold tracking-tight">
                Mis direcciones
            </h1>
            <button
                type="button"
                class="rounded-md border px-4 py-2 text-sm font-medium"
                @click="nueva"
            >
                Agregar dirección
            </button>
        </div>

        <p
            v-if="direcciones.length === 0 && !abierto"
            class="text-sm text-muted-foreground"
        >
            No tienes direcciones guardadas.
        </p>

        <ul
            v-if="direcciones.length"
            class="divide-y rounded-md border bg-surface text-sm"
        >
            <li
                v-for="direccion in direcciones"
                :key="direccion.id"
                class="flex flex-wrap items-start justify-between gap-3 px-4 py-3"
            >
                <span>
                    <span class="block font-medium">
                        {{ direccion.etiqueta ?? direccion.destinatario }}
                        <span
                            v-if="direccion.predeterminada"
                            class="font-normal text-muted-foreground"
                            >(predeterminada)</span
                        >
                    </span>
                    <span class="block text-muted-foreground">
                        {{ direccion.calle }} {{ direccion.numero_exterior
                        }}{{
                            direccion.numero_interior
                                ? ` int. ${direccion.numero_interior}`
                                : ''
                        }}, {{ direccion.colonia }}, {{ direccion.municipio }},
                        {{ direccion.estado }}, C.P.
                        {{ direccion.codigo_postal }}
                    </span>
                </span>
                <span class="flex gap-3">
                    <button
                        type="button"
                        class="underline underline-offset-4"
                        @click="editar(direccion)"
                    >
                        Editar
                    </button>
                    <button
                        type="button"
                        class="underline underline-offset-4 hover:text-destructive"
                        @click="eliminar(direccion)"
                    >
                        Eliminar
                    </button>
                </span>
            </li>
        </ul>

        <form
            v-if="abierto"
            class="grid gap-4 rounded-md border bg-surface p-4 sm:grid-cols-2"
            novalidate
            @submit.prevent="guardar"
        >
            <h2 class="text-sm font-medium sm:col-span-2">
                {{ editando === null ? 'Nueva dirección' : 'Editar dirección' }}
            </h2>
            <div
                v-for="campo in campos"
                :key="campo.clave"
                class="flex flex-col gap-1.5 text-sm"
                :class="campo.ancho"
            >
                <label :for="`dir-${campo.clave}`" class="font-medium">{{
                    campo.etiqueta
                }}</label>
                <input
                    :id="`dir-${campo.clave}`"
                    v-model="form[campo.clave]"
                    type="text"
                    :inputmode="
                        campo.clave === 'codigo_postal' ? 'numeric' : undefined
                    "
                    class="h-11 rounded-md border bg-background px-3"
                />
                <p
                    v-if="form.errors[campo.clave]"
                    class="text-xs text-destructive"
                >
                    {{ form.errors[campo.clave] }}
                </p>
            </div>
            <label class="flex items-center gap-2 text-sm sm:col-span-2">
                <input v-model="form.es_predeterminada" type="checkbox" />
                Usar como dirección predeterminada
            </label>
            <div class="flex gap-3 sm:col-span-2">
                <button
                    type="submit"
                    class="rounded-md bg-foreground px-4 py-2 text-sm font-medium text-background disabled:opacity-60"
                    :disabled="form.processing"
                >
                    Guardar
                </button>
                <button
                    type="button"
                    class="rounded-md border px-4 py-2 text-sm"
                    @click="abierto = false"
                >
                    Cancelar
                </button>
            </div>
        </form>
    </div>
</template>
