<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import CampoSelect from '@/components/catalogo/CampoSelect.vue';
import { PATRON_PESOS } from '@/components/catalogo/importes';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { create, index, store } from '@/routes/admin/catalogo/productos';
import type { BreadcrumbItem, OpcionSelector } from '@/types';
import type { OpcionCategoria, OpcionEnum } from '@/types/catalogo';

const props = defineProps<{
    categorias: OpcionCategoria[];
    tipos: OpcionEnum[];
    permisos: { precios: boolean; costos: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Productos', href: index() },
            { title: 'Nuevo producto', href: create() },
        ] satisfies BreadcrumbItem[],
    },
});

const opcionesCategoria = computed<OpcionSelector[]>(() =>
    props.categorias.map((categoria) => ({
        valor: String(categoria.id),
        etiqueta: categoria.ruta,
    })),
);

const formulario = useForm({
    nombre: '',
    tipo: props.tipos[0]?.valor ?? 'terminado',
    categoria_producto_id: '',
    sku: '',
    precio: '',
    costo_estimado: '',
});

function guardar(): void {
    formulario
        .transform((datos) => {
            const { precio, costo_estimado, ...resto } = datos;

            return {
                ...resto,
                ...(props.permisos.precios ? { precio } : {}),
                ...(props.permisos.costos ? { costo_estimado } : {}),
            };
        })
        .submit(store());
}
</script>

<template>
    <Head title="Nuevo producto" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Nuevo producto"
            descripcion="Se crea como borrador con una variante predeterminada. Completa descripciones, multimedia y variantes al editarlo."
        />

        <form
            class="flex max-w-3xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <section
                class="rounded-md border bg-surface"
                aria-labelledby="seccion-producto"
            >
                <div class="border-b px-4 py-2.5">
                    <h2 id="seccion-producto" class="text-compacto font-medium">
                        Datos básicos
                    </h2>
                </div>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre"
                        :error="formulario.errors.nombre"
                        requerido
                        class="sm:col-span-2"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.nombre"
                            maxlength="160"
                            required
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Tipo"
                        :error="formulario.errors.tipo"
                        requerido
                    >
                        <CampoSelect
                            :id="id"
                            v-model="formulario.tipo"
                            :opciones="tipos"
                            :invalido="invalido"
                            :described-by="describedBy"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Categoría"
                        :error="formulario.errors.categoria_producto_id"
                        opcional
                    >
                        <CampoSelect
                            :id="id"
                            v-model="formulario.categoria_producto_id"
                            :opciones="opcionesCategoria"
                            texto-vacio="Sin categoría"
                            :invalido="invalido"
                            :described-by="describedBy"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="SKU"
                        :error="formulario.errors.sku"
                        ayuda="Si lo dejas vacío se genera a partir del nombre."
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.sku"
                            maxlength="60"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono uppercase md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-if="permisos.precios"
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Precio de venta (MXN)"
                        :error="formulario.errors.precio"
                        ayuda="En pesos, con hasta dos decimales."
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.precio"
                            inputmode="decimal"
                            :pattern="PATRON_PESOS"
                            placeholder="0.00"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-if="permisos.costos"
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Costo estimado (MXN)"
                        :error="formulario.errors.costo_estimado"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.costo_estimado"
                            inputmode="decimal"
                            :pattern="PATRON_PESOS"
                            placeholder="0.00"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 text-right tabular-nums md:text-compacto"
                        />
                    </CampoFormulario>
                </div>
            </section>

            <div class="flex items-center gap-2">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    Crear producto
                </Button>
                <Button as-child variant="ghost" size="sm">
                    <Link :href="index()">Cancelar</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
