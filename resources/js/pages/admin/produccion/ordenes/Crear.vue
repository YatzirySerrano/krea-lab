<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { claseInput, claseSelect } from '@/components/maquinaria/presentacion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { create, index, store } from '@/routes/admin/produccion/ordenes';

const props = defineProps<{
    variantes: { id: number; etiqueta: string }[];
    almacenes: { id: number; nombre: string; es_predeterminado: boolean }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Órdenes de producción', href: index() },
            { title: 'Orden para stock', href: create() },
        ],
    },
});

const formulario = useForm({
    variante_producto_id: '',
    almacen_id: String(props.almacenes[0]?.id ?? ''),
    cantidad: '',
    prioridad: '2',
    fecha_compromiso: '',
    notas: '',
});
</script>

<template>
    <Head title="Orden para stock" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Orden de producción para stock"
            descripcion="Solo aparecen variantes con inventario y receta activa. La orden se crea en borrador; al planificarla se congela la receta vigente."
        />

        <form
            class="flex max-w-2xl flex-col gap-4 px-4 pb-8 md:px-6"
            novalidate
            @submit.prevent="formulario.submit(store())"
        >
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Producto y variante"
                :error="formulario.errors.variante_producto_id"
            >
                <select
                    :id="id"
                    v-model="formulario.variante_producto_id"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    :class="claseSelect"
                >
                    <option value="" disabled>Selecciona una variante</option>
                    <option
                        v-for="variante in variantes"
                        :key="variante.id"
                        :value="String(variante.id)"
                    >
                        {{ variante.etiqueta }}
                    </option>
                </select>
            </CampoFormulario>

            <div class="grid gap-4 sm:grid-cols-3">
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Cantidad"
                    :error="formulario.errors.cantidad"
                >
                    <Input
                        :id="id"
                        v-model="formulario.cantidad"
                        inputmode="decimal"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="[claseInput, 'text-right tabular-nums']"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Prioridad"
                    :error="formulario.errors.prioridad"
                >
                    <select
                        :id="id"
                        v-model="formulario.prioridad"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="claseSelect"
                    >
                        <option value="1">Alta</option>
                        <option value="2">Normal</option>
                        <option value="3">Baja</option>
                    </select>
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Fecha compromiso"
                    :error="formulario.errors.fecha_compromiso"
                    opcional
                >
                    <Input
                        :id="id"
                        v-model="formulario.fecha_compromiso"
                        type="date"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        :class="claseInput"
                    />
                </CampoFormulario>
            </div>

            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Almacén"
                :error="formulario.errors.almacen_id"
            >
                <select
                    :id="id"
                    v-model="formulario.almacen_id"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    :class="claseSelect"
                >
                    <option
                        v-for="almacen in almacenes"
                        :key="almacen.id"
                        :value="String(almacen.id)"
                    >
                        {{ almacen.nombre }}
                    </option>
                </select>
            </CampoFormulario>

            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Notas"
                :error="formulario.errors.notas"
                opcional
            >
                <Textarea
                    :id="id"
                    v-model="formulario.notas"
                    rows="3"
                    maxlength="2000"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    class="md:text-compacto"
                />
            </CampoFormulario>

            <div class="flex gap-2">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    Crear orden
                </Button>
                <Button as-child variant="outline" size="sm">
                    <Link :href="index()">Cancelar</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
