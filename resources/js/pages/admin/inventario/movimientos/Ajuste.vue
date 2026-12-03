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
import { create, store } from '@/routes/admin/inventario/ajustes';
import { index as movimientosIndex } from '@/routes/admin/inventario/movimientos';
import type { OpcionSelector } from '@/types';
import type {
    ArticuloResumen,
    OpcionSelectorAlmacen,
    TipoAjuste,
} from '@/types/inventario';

const props = defineProps<{
    tipos: TipoAjuste[];
    almacenes: OpcionSelectorAlmacen[];
    articulo: ArticuloResumen | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Movimientos', href: movimientosIndex() },
            { title: 'Registrar ajuste', href: create() },
        ],
    },
});

const articulo = ref<ArticuloResumen | null>(props.articulo);
const almacenPredeterminado =
    props.almacenes.find((almacen) => almacen.es_predeterminado)?.valor ??
    props.almacenes[0]?.valor ??
    '';

const formulario = useForm({
    clave_idempotencia: nuevaClaveIdempotencia(),
    tipo: props.tipos[0]?.valor ?? '',
    articulo_inventario_id: props.articulo?.id ?? (null as number | null),
    almacen_id: almacenPredeterminado,
    cantidad: '',
    costo_unitario: '',
    motivo: '',
});

const opcionesTipo = computed<OpcionSelector[]>(() =>
    props.tipos.map(({ valor, etiqueta }) => ({ valor, etiqueta })),
);
const opcionesAlmacen = computed<OpcionSelector[]>(() =>
    props.almacenes.map(({ valor, etiqueta }) => ({ valor, etiqueta })),
);
const tipoActual = computed(
    () => props.tipos.find((tipo) => tipo.valor === formulario.tipo) ?? null,
);

function alElegirArticulo(seleccionado: ArticuloResumen | null): void {
    articulo.value = seleccionado;
    formulario.articulo_inventario_id = seleccionado?.id ?? null;
}

function guardar(): void {
    formulario
        .transform((datos) => ({
            ...datos,
            costo_unitario: tipoActual.value?.requiere_costo
                ? datos.costo_unitario
                : '',
        }))
        .submit(store(), {
            preserveScroll: true,
            onSuccess: () => {
                formulario.clave_idempotencia = nuevaClaveIdempotencia();
            },
        });
}
</script>

<template>
    <Head title="Registrar ajuste" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Registrar ajuste de inventario"
            descripcion="Inventario inicial, ajustes por conteo, mermas y producto dañado. Cada ajuste queda en la bitácora con su motivo."
        />

        <form
            class="flex max-w-2xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <Aviso v-if="almacenes.length === 0" tono="advertencia">
                No hay almacenes activos. Registra un almacén antes de capturar
                movimientos.
            </Aviso>

            <section
                class="grid gap-4 rounded-md border bg-surface p-4 sm:grid-cols-2"
                aria-label="Datos del ajuste"
            >
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Tipo de ajuste"
                    :error="formulario.errors.tipo"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.tipo"
                        :opciones="opcionesTipo"
                        etiqueta="Tipo de ajuste"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id }"
                    etiqueta="Almacén"
                    :error="formulario.errors.almacen_id"
                    requerido
                >
                    <SelectorFiltro
                        :id="id"
                        v-model="formulario.almacen_id"
                        :opciones="opcionesAlmacen"
                        etiqueta="Almacén"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Artículo"
                    :error="formulario.errors.articulo_inventario_id"
                    requerido
                    class="sm:col-span-2"
                >
                    <SelectorArticulo
                        :id="id"
                        :model-value="articulo"
                        :almacen-id="formulario.almacen_id"
                        :invalido="invalido"
                        :described-by="describedBy"
                        @update:model-value="alElegirArticulo"
                    />
                </CampoFormulario>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Cantidad"
                    :error="formulario.errors.cantidad"
                    :ayuda="
                        tipoActual
                            ? tipoActual.es_entrada
                                ? `Entrada${articulo ? ` en ${articulo.unidad}` : ''}.`
                                : `Salida${articulo ? ` en ${articulo.unidad}` : ''}; no puede dejar el almacén en negativo salvo que el artículo lo permita.`
                            : undefined
                    "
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
                    v-if="tipoActual?.requiere_costo"
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Costo unitario (pesos)"
                    :error="formulario.errors.costo_unitario"
                    :ayuda="`Pesos por ${articulo?.unidad ?? 'unidad'}, sin impuestos. Define el costo promedio inicial.`"
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.costo_unitario"
                        inputmode="decimal"
                        autocomplete="off"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="h-8 text-right tabular-nums md:text-compacto"
                    />
                </CampoFormulario>
                <p
                    v-else
                    class="self-end text-xs text-muted-foreground sm:pb-2"
                >
                    Se valora al costo promedio vigente del artículo.
                </p>
                <CampoFormulario
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Motivo"
                    :error="formulario.errors.motivo"
                    ayuda="Obligatorio. Ej.: conteo físico del 2 de diciembre, rollo dañado por humedad."
                    requerido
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
                    :disabled="formulario.processing || almacenes.length === 0"
                >
                    <Spinner v-if="formulario.processing" />
                    Registrar ajuste
                </Button>
                <Button as-child variant="outline" size="sm">
                    <Link :href="movimientosIndex()">Cancelar</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
