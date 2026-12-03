<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { nuevaClaveIdempotencia } from '@/components/inventario/formato';
import SelectorArticulo from '@/components/inventario/SelectorArticulo.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { index as movimientosIndex } from '@/routes/admin/inventario/movimientos';
import { create, store } from '@/routes/admin/inventario/transferencias';
import type { OpcionSelector } from '@/types';
import type {
    ArticuloResumen,
    OpcionSelectorAlmacen,
} from '@/types/inventario';

const props = defineProps<{
    almacenes: OpcionSelectorAlmacen[];
    articulo: ArticuloResumen | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Movimientos', href: movimientosIndex() },
            { title: 'Transferencia', href: create() },
        ],
    },
});

const articulo = ref<ArticuloResumen | null>(props.articulo);

const formulario = useForm({
    clave_idempotencia: nuevaClaveIdempotencia(),
    articulo_inventario_id: props.articulo?.id ?? (null as number | null),
    almacen_origen_id:
        props.almacenes.find((almacen) => almacen.es_predeterminado)?.valor ??
        '',
    almacen_destino_id: '',
    cantidad: '',
    motivo: '',
});

const opcionesAlmacen = computed<OpcionSelector[]>(() =>
    props.almacenes.map(({ valor, etiqueta }) => ({ valor, etiqueta })),
);
const opcionesDestino = computed<OpcionSelector[]>(() =>
    opcionesAlmacen.value.filter(
        (opcion) => opcion.valor !== formulario.almacen_origen_id,
    ),
);

function alElegirArticulo(seleccionado: ArticuloResumen | null): void {
    articulo.value = seleccionado;
    formulario.articulo_inventario_id = seleccionado?.id ?? null;
}

function guardar(): void {
    formulario.submit(store(), {
        preserveScroll: true,
        onSuccess: () => {
            formulario.clave_idempotencia = nuevaClaveIdempotencia();
        },
    });
}
</script>

<template>
    <Head title="Transferencia entre almacenes" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Transferencia entre almacenes"
            descripcion="Registra la salida del almacén de origen y la entrada en el destino en una sola operación, al costo promedio vigente."
        />

        <form
            class="flex max-w-2xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <Aviso v-if="almacenes.length < 2" tono="advertencia">
                Se necesitan al menos dos almacenes activos para transferir.
            </Aviso>

            <section
                class="grid gap-4 rounded-md border bg-surface p-4 sm:grid-cols-2"
                aria-label="Datos de la transferencia"
            >
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Almacén de origen"
                    :error="formulario.errors.almacen_origen_id"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.almacen_origen_id"
                        :opciones="opcionesAlmacen"
                        etiqueta="Almacén de origen"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Almacén destino"
                    :error="formulario.errors.almacen_destino_id"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.almacen_destino_id"
                        :opciones="opcionesDestino"
                        etiqueta="Almacén destino"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Artículo"
                    :error="formulario.errors.articulo_inventario_id"
                    ayuda="La existencia mostrada es la del almacén de origen."
                    requerido
                    class="sm:col-span-2"
                >
                    <SelectorArticulo
                        :id="id"
                        :model-value="articulo"
                        :almacen-id="formulario.almacen_origen_id"
                        :invalido="invalido"
                        :described-by="describedBy"
                        @update:model-value="alElegirArticulo"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Cantidad"
                    :error="formulario.errors.cantidad"
                    :ayuda="articulo ? `En ${articulo.unidad}.` : undefined"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.cantidad"
                        inputmode="decimal"
                        autocomplete="off"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="h-8 text-right tabular-nums md:text-compacto"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Motivo"
                    :error="formulario.errors.motivo"
                    opcional
                    class="sm:col-span-2"
                >
                    <Textarea
                        :id="id"
                        v-model="formulario.motivo"
                        rows="2"
                        maxlength="500"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="md:text-compacto"
                    />
                </CampoFormulario>
                <InputError
                    :message="formulario.errors.clave_idempotencia"
                    class="sm:col-span-2"
                />
            </section>

            <div class="flex gap-2">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing || almacenes.length < 2"
                >
                    <Spinner v-if="formulario.processing" />
                    Transferir
                </Button>
                <Button as-child variant="outline" size="sm">
                    <Link :href="movimientosIndex()">Cancelar</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
