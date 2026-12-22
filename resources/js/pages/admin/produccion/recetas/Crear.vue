<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import {
    claseInput,
    claseSeccion,
    claseSelect,
} from '@/components/maquinaria/presentacion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { create, index, store } from '@/routes/admin/produccion/recetas';
import type { ProductoParaReceta } from '@/types/produccion';

const props = defineProps<{
    productos: ProductoParaReceta[];
    productoInicial: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Recetas', href: index() },
            { title: 'Nueva receta', href: create() },
        ],
    },
});

const formulario = useForm({
    producto_id:
        props.productoInicial !== null &&
        props.productos.some((p) => p.id === props.productoInicial)
            ? String(props.productoInicial)
            : '',
    variante_producto_id: '',
    nombre: '',
});

const productoSeleccionado = computed(
    () =>
        props.productos.find(
            (producto) => String(producto.id) === formulario.producto_id,
        ) ?? null,
);

watch(
    () => formulario.producto_id,
    () => {
        formulario.variante_producto_id = '';

        if (formulario.nombre === '' && productoSeleccionado.value) {
            formulario.nombre = productoSeleccionado.value.nombre;
        }
    },
);

function guardar(): void {
    formulario.submit(store(), { preserveScroll: true });
}
</script>

<template>
    <Head title="Nueva receta" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Nueva receta"
            descripcion="Al crearla se abre el borrador de la versión 1 para capturar componentes y operaciones."
        />

        <div v-if="productos.length === 0" class="px-4 py-6 md:px-6">
            <EstadoVacio
                titulo="No hay productos disponibles"
                descripcion="Registra primero el producto en el catálogo para poder asociarle una receta."
            />
        </div>

        <form
            v-else
            class="flex max-w-3xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <section :class="claseSeccion" aria-labelledby="seccion-receta">
                <h2
                    id="seccion-receta"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Producto y nombre
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Producto"
                        requerido
                        :error="formulario.errors.producto_id"
                    >
                        <select
                            :id="id"
                            v-model="formulario.producto_id"
                            :class="claseSelect"
                            :aria-invalid="invalido"
                            :aria-describedby="describedBy"
                        >
                            <option value="" disabled>Selecciona…</option>
                            <option
                                v-for="producto in productos"
                                :key="producto.id"
                                :value="String(producto.id)"
                            >
                                {{ producto.nombre }}
                            </option>
                        </select>
                    </CampoFormulario>

                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Variante"
                        opcional
                        ayuda="Sin variante, la receta aplica a todas las variantes del producto."
                        :error="formulario.errors.variante_producto_id"
                    >
                        <select
                            :id="id"
                            v-model="formulario.variante_producto_id"
                            :class="claseSelect"
                            :disabled="
                                !productoSeleccionado ||
                                productoSeleccionado.variantes.length === 0
                            "
                            :aria-invalid="invalido"
                            :aria-describedby="describedBy"
                        >
                            <option value="">Todas las variantes</option>
                            <option
                                v-for="variante in productoSeleccionado?.variantes ??
                                []"
                                :key="variante.id"
                                :value="String(variante.id)"
                            >
                                {{ variante.nombre }} · {{ variante.sku }}
                            </option>
                        </select>
                    </CampoFormulario>

                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        class="sm:col-span-2"
                        etiqueta="Nombre de la receta"
                        requerido
                        :error="formulario.errors.nombre"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.nombre"
                            :class="claseInput"
                            maxlength="150"
                            :aria-invalid="invalido"
                            :aria-describedby="describedBy"
                        />
                    </CampoFormulario>
                </div>
            </section>

            <div class="flex items-center justify-end gap-2">
                <Button as-child variant="outline" size="sm">
                    <Link :href="index()">Cancelar</Link>
                </Button>
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    Crear receta
                </Button>
            </div>
        </form>
    </div>
</template>
