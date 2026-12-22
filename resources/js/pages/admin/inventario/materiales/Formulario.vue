<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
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
} from '@/routes/admin/inventario/materiales';
import type { BreadcrumbItem, OpcionSelector } from '@/types';
import type { MaterialEdicion } from '@/types/inventario';

const props = defineProps<{
    material: MaterialEdicion | null;
    unidades: OpcionSelector[];
    categorias: OpcionSelector[];
}>();

defineOptions({
    layout: (paginaProps: {
        material: { id: number; nombre: string } | null;
    }) => ({
        breadcrumbs: (paginaProps.material
            ? [
                  { title: 'Materiales', href: index() },
                  {
                      title: paginaProps.material.nombre,
                      href: show(paginaProps.material.id),
                  },
                  { title: 'Editar', href: edit(paginaProps.material.id) },
              ]
            : [
                  { title: 'Materiales', href: index() },
                  { title: 'Nuevo material', href: create() },
              ]) satisfies BreadcrumbItem[],
    }),
});

const esEdicion = computed(() => props.material !== null);

const formulario = useForm({
    nombre: props.material?.nombre ?? '',
    sku: props.material?.sku ?? '',
    categoria_material_id: props.material?.categoria_material_id
        ? String(props.material.categoria_material_id)
        : '',
    marca: props.material?.marca ?? '',
    color: props.material?.color ?? '',
    descripcion: props.material?.descripcion ?? '',
    unidad_medida_id: props.material
        ? String(props.material.unidad_medida_id)
        : '',
    stock_minimo: props.material?.stock_minimo ?? '',
    stock_maximo: props.material?.stock_maximo ?? '',
    permite_negativo: props.material?.permite_negativo ?? false,
    controla_lotes: props.material?.controla_lotes ?? false,
    activo: props.material?.activo ?? true,
});

function guardar(): void {
    formulario.submit(props.material ? update(props.material.id) : store(), {
        preserveScroll: true,
    });
}

const claseSeccion = 'rounded-md border bg-surface';
const claseTitulo = 'border-b px-4 py-2.5 text-compacto font-medium';
const claseInput = 'h-8 md:text-compacto';
</script>

<template>
    <Head
        :title="esEdicion ? `Editar ${material?.nombre}` : 'Nuevo material'"
    />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="
                esEdicion ? `Editar ${material?.nombre}` : 'Nuevo material'
            "
            descripcion="El material se registra junto con su artículo de inventario (unidad, mínimos y reglas de existencia)."
        />

        <form
            class="flex max-w-3xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <section :class="claseSeccion" aria-labelledby="seccion-datos">
                <h2 id="seccion-datos" :class="claseTitulo">Datos generales</h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre"
                        :error="formulario.errors.nombre"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.nombre"
                            maxlength="150"
                            autocomplete="off"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="SKU"
                        :error="formulario.errors.sku"
                        ayuda="Único. Se guarda en mayúsculas."
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.sku"
                            maxlength="60"
                            autocomplete="off"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'font-mono uppercase']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Categoría"
                        :error="formulario.errors.categoria_material_id"
                        opcional
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="formulario.categoria_material_id"
                            :opciones="categorias"
                            etiqueta="Categoría de material"
                            texto-todos="Sin categoría"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Marca"
                        :error="formulario.errors.marca"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.marca"
                            maxlength="100"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Color"
                        :error="formulario.errors.color"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.color"
                            maxlength="60"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Descripción"
                        :error="formulario.errors.descripcion"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.descripcion"
                            rows="3"
                            maxlength="2000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                </div>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-inventario">
                <h2 id="seccion-inventario" :class="claseTitulo">
                    Control de inventario
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-3">
                    <Aviso
                        v-if="material?.tiene_movimientos"
                        class="sm:col-span-3"
                    >
                        Este material ya tiene movimientos: la unidad de medida
                        no puede cambiarse.
                    </Aviso>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Unidad de medida"
                        :error="formulario.errors.unidad_medida_id"
                        requerido
                    >
                        <select
                            :id="id"
                            v-model="formulario.unidad_medida_id"
                            :disabled="material?.tiene_movimientos"
                            :aria-invalid="
                                formulario.errors.unidad_medida_id
                                    ? true
                                    : undefined
                            "
                            class="h-8 w-full rounded-md border border-input bg-transparent px-2.5 text-compacto shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60 dark:bg-input/30"
                        >
                            <option value="" disabled>Selecciona…</option>
                            <option
                                v-for="unidad in unidades"
                                :key="unidad.valor"
                                :value="unidad.valor"
                            >
                                {{ unidad.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Stock mínimo"
                        :error="formulario.errors.stock_minimo"
                        ayuda="Debajo de este total se genera una alerta."
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.stock_minimo"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Stock máximo"
                        :error="formulario.errors.stock_maximo"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.stock_maximo"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <div class="flex flex-col gap-3 sm:col-span-3">
                        <label
                            class="flex items-center justify-between gap-3 text-compacto"
                        >
                            <span>
                                Permitir existencias negativas
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Solo para insumos que se consumen antes de
                                    registrar su entrada.</span
                                >
                            </span>
                            <Switch v-model="formulario.permite_negativo" />
                        </label>
                        <label
                            class="flex items-center justify-between gap-3 text-compacto"
                        >
                            <span>
                                Controlar por lotes
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Cada entrada y salida exige un lote (con
                                    caducidad opcional). Solo puede cambiarse
                                    mientras el material no tenga
                                    existencias.</span
                                >
                            </span>
                            <Switch v-model="formulario.controla_lotes" />
                        </label>
                        <p
                            v-if="formulario.errors.controla_lotes"
                            class="text-xs text-danger-foreground"
                        >
                            {{ formulario.errors.controla_lotes }}
                        </p>
                        <label
                            class="flex items-center justify-between gap-3 text-compacto"
                        >
                            <span>
                                Activo
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Un material inactivo no admite movimientos
                                    ni compras.</span
                                >
                            </span>
                            <Switch v-model="formulario.activo" />
                        </label>
                    </div>
                </div>
            </section>

            <div class="flex gap-2">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    {{ esEdicion ? 'Guardar cambios' : 'Crear material' }}
                </Button>
                <Button as-child variant="outline" size="sm">
                    <Link :href="material ? show(material.id) : index()"
                        >Cancelar</Link
                    >
                </Button>
            </div>
        </form>
    </div>
</template>
