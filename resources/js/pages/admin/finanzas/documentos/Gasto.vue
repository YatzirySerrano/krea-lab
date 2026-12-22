<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import {
    claseInput,
    claseSeccion,
    claseTituloSeccion,
} from '@/components/finanzas/estados';
import { nuevaClaveIdempotencia } from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/admin/finanzas/documentos';
import { create, store } from '@/routes/admin/finanzas/gastos';
import type { OpcionSelector } from '@/types';

const props = defineProps<{
    categorias: (OpcionSelector & { tipo: string })[];
    proveedores: OpcionSelector[];
    cuentas: OpcionSelector[];
    metodos: OpcionSelector[];
    hoy: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Cuentas por pagar',
                href: index({ query: { naturaleza: 'por_pagar' } }),
            },
            { title: 'Registrar gasto', href: create() },
        ],
    },
});

const formulario = useForm({
    categoria_financiera_id: '',
    concepto: '',
    proveedor_id: '',
    fecha: props.hoy,
    fecha_vencimiento: '',
    subtotal: '',
    impuesto: '',
    referencia_externa: '',
    contado: false,
    cuenta_financiera_id: '',
    metodo: '',
    clave_idempotencia: nuevaClaveIdempotencia(),
});

const opcionesCategoria = computed<OpcionSelector[]>(() =>
    props.categorias.map((c) => ({
        valor: c.valor,
        etiqueta: `${c.etiqueta} · ${c.tipo}`,
    })),
);

const errorGeneral = computed(() => {
    const errores = formulario.errors as Record<string, string | undefined>;

    return Object.entries(errores).find(
        ([clave, valor]) => !(clave in formulario.data()) && valor,
    )?.[1];
});

function guardar(): void {
    formulario.submit(store(), { preserveScroll: true });
}
</script>

<template>
    <Head title="Registrar gasto" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Registrar gasto"
            descripcion="Crea una cuenta por pagar. Si se pagó al momento, marca «Pagado de contado» y se registra también el pago."
        />

        <form
            class="flex max-w-4xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <Aviso v-if="errorGeneral" tono="peligro">{{ errorGeneral }}</Aviso>
            <section :class="claseSeccion" aria-labelledby="seccion-gasto">
                <h2 id="seccion-gasto" :class="claseTituloSeccion">Gasto</h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Categoría"
                        :error="formulario.errors.categoria_financiera_id"
                        requerido
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="formulario.categoria_financiera_id"
                            :opciones="opcionesCategoria"
                            etiqueta="Categoría"
                            texto-todos="Selecciona…"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Proveedor"
                        :error="formulario.errors.proveedor_id"
                        opcional
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="formulario.proveedor_id"
                            :opciones="proveedores"
                            etiqueta="Proveedor"
                            texto-todos="Sin proveedor"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Concepto"
                        :error="formulario.errors.concepto"
                        requerido
                        class="sm:col-span-2"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.concepto"
                            maxlength="200"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Fecha del gasto"
                        :error="formulario.errors.fecha"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Vencimiento"
                        :error="formulario.errors.fecha_vencimiento"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha_vencimiento"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Subtotal sin impuestos (MXN)"
                        :error="formulario.errors.subtotal"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.subtotal"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Impuestos acreditables (MXN)"
                        :error="formulario.errors.impuesto"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.impuesto"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Referencia (factura del proveedor)"
                        :error="formulario.errors.referencia_externa"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.referencia_externa"
                            maxlength="120"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                </div>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-pago">
                <h2 id="seccion-pago" :class="claseTituloSeccion">Pago</h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <label
                        class="flex items-center gap-2 text-compacto sm:col-span-2"
                    >
                        <Checkbox v-model="formulario.contado" />
                        Pagado de contado
                    </label>
                    <template v-if="formulario.contado">
                        <CampoFormulario
                            v-slot="{ id }"
                            etiqueta="Cuenta"
                            :error="formulario.errors.cuenta_financiera_id"
                            requerido
                        >
                            <SelectorFiltro
                                :id="id"
                                v-model="formulario.cuenta_financiera_id"
                                :opciones="cuentas"
                                etiqueta="Cuenta"
                                texto-todos="Selecciona…"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id }"
                            etiqueta="Método"
                            :error="formulario.errors.metodo"
                            requerido
                        >
                            <SelectorFiltro
                                :id="id"
                                v-model="formulario.metodo"
                                :opciones="metodos"
                                etiqueta="Método"
                                texto-todos="Selecciona…"
                            />
                        </CampoFormulario>
                    </template>
                </div>
            </section>

            <div class="flex justify-end">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    Registrar gasto
                </Button>
            </div>
        </form>
    </div>
</template>
