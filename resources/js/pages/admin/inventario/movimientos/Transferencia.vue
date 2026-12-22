<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { nuevaClaveIdempotencia } from '@/components/inventario/formato';
import SelectorArticulo from '@/components/inventario/SelectorArticulo.vue';
import {
    ubicacionesDe,
    useExistenciasArticulo,
} from '@/components/inventario/ubicacionesYLotes';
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
    UbicacionesPorAlmacen,
} from '@/types/inventario';

const props = defineProps<{
    almacenes: OpcionSelectorAlmacen[];
    ubicaciones: UbicacionesPorAlmacen;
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
    ubicacion_origen_id: '',
    ubicacion_destino_id: '',
    lote_codigo: '',
    cantidad: '',
    motivo: '',
});

const opcionesAlmacen = computed<OpcionSelector[]>(() =>
    props.almacenes.map(({ valor, etiqueta }) => ({ valor, etiqueta })),
);
const ubicacionesOrigen = computed<OpcionSelector[]>(() =>
    ubicacionesDe(props.ubicaciones, formulario.almacen_origen_id),
);
const ubicacionesDestino = computed<OpcionSelector[]>(() =>
    ubicacionesDe(props.ubicaciones, formulario.almacen_destino_id),
);
const esReubicacion = computed(
    () =>
        formulario.almacen_origen_id !== '' &&
        formulario.almacen_origen_id === formulario.almacen_destino_id,
);
/** Se requiere otro almacén, o bien un almacén con ubicaciones para mover entre ellas. */
const puedeTransferir = computed(
    () =>
        props.almacenes.length >= 2 ||
        props.almacenes.some(
            (almacen) =>
                ubicacionesDe(props.ubicaciones, almacen.valor).length > 0,
        ),
);

watch(
    () => formulario.almacen_origen_id,
    () => {
        formulario.ubicacion_origen_id = '';
    },
);
watch(
    () => formulario.almacen_destino_id,
    () => {
        formulario.ubicacion_destino_id = '';
    },
);

const controlaLotes = computed(() => articulo.value?.controla_lotes ?? false);
const { sugerenciasLote } = useExistenciasArticulo(
    computed(() => (controlaLotes.value ? (articulo.value?.id ?? null) : null)),
    computed(() => formulario.almacen_origen_id),
    computed(() => formulario.ubicacion_origen_id),
);
const errorLote = computed(
    () => (formulario.errors as Record<string, string | undefined>).lote,
);

function alElegirArticulo(seleccionado: ArticuloResumen | null): void {
    articulo.value = seleccionado;
    formulario.articulo_inventario_id = seleccionado?.id ?? null;
    formulario.lote_codigo = '';
}

function guardar(): void {
    formulario
        .transform((datos) => ({
            ...datos,
            lote_codigo: controlaLotes.value ? datos.lote_codigo : '',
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
    <Head title="Transferencia de inventario" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Transferencia de inventario"
            descripcion="Registra la salida del origen y la entrada en el destino en una sola operación, al costo promedio vigente. Para reubicar dentro de un almacén, elige el mismo almacén y otra ubicación."
        />

        <form
            class="flex max-w-2xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <Aviso v-if="!puedeTransferir" tono="advertencia">
                Se necesitan dos almacenes activos, o un almacén con ubicaciones
                internas, para transferir.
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
                        :opciones="opcionesAlmacen"
                        etiqueta="Almacén destino"
                        texto-todos="Selecciona…"
                    />
                </CampoFormulario>
                <template
                    v-if="
                        ubicacionesOrigen.length > 0 ||
                        ubicacionesDestino.length > 0
                    "
                >
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Ubicación de origen"
                        :error="formulario.errors.ubicacion_origen_id"
                        opcional
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="formulario.ubicacion_origen_id"
                            :opciones="ubicacionesOrigen"
                            etiqueta="Ubicación de origen"
                            texto-todos="Sin ubicación específica"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Ubicación destino"
                        :error="formulario.errors.ubicacion_destino_id"
                        :ayuda="
                            esReubicacion
                                ? 'Reubicación: debe ser distinta de la de origen.'
                                : undefined
                        "
                        :opcional="!esReubicacion"
                        :requerido="esReubicacion"
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="formulario.ubicacion_destino_id"
                            :opciones="ubicacionesDestino"
                            etiqueta="Ubicación destino"
                            texto-todos="Sin ubicación específica"
                        />
                    </CampoFormulario>
                </template>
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
                    v-if="controlaLotes"
                    v-slot="{ id, invalido, describedBy }"
                    etiqueta="Lote"
                    :error="formulario.errors.lote_codigo ?? errorLote"
                    ayuda="Sale y entra el mismo lote; debe tener existencia en el origen."
                    requerido
                >
                    <Input
                        :id="id"
                        v-model="formulario.lote_codigo"
                        autocomplete="off"
                        maxlength="60"
                        list="sugerencias-lote-transferencia"
                        :aria-invalid="invalido || undefined"
                        :aria-describedby="describedBy"
                        class="h-8 font-mono uppercase md:text-compacto"
                    />
                    <datalist id="sugerencias-lote-transferencia">
                        <option
                            v-for="sugerencia in sugerenciasLote"
                            :key="sugerencia.codigo"
                            :value="sugerencia.codigo"
                        >
                            {{ sugerencia.descripcion }}
                        </option>
                    </datalist>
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
                    :disabled="formulario.processing || !puedeTransferir"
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
