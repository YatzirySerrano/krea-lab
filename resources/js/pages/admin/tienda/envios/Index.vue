<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { PackageCheck } from '@lucide/vue';
import { computed, ref } from 'vue';
import BarraFiltros from '@/components/admin/BarraFiltros.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { claseInput } from '@/components/finanzas/estados';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { show as pedidoShow } from '@/routes/admin/comercial/pedidos';
import { index, update } from '@/routes/admin/tienda/envios';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';

type EnvioFila = {
    id: number;
    pedido_id: number;
    folio: string;
    cliente: string;
    pedido_estado: string;
    pago: string;
    metodo: string;
    tipo: string;
    estado: string;
    estado_etiqueta: string;
    transiciones: OpcionSelector[];
    paqueteria: string | null;
    numero_guia: string | null;
    url_rastreo: string | null;
    costo_centavos: number;
    creado: string | null;
};

const props = defineProps<{
    envios: Paginador<EnvioFila>;
    filtros: { buscar: string; estado: string };
    estados: OpcionSelector[];
    puedeGestionar: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Envíos', href: index() }] },
});

const hayFiltros = computed(() =>
    Object.values(props.filtros).some((v) => v !== ''),
);
const columnas: ColumnaTabla[] = [
    { clave: 'folio', titulo: 'Pedido' },
    { clave: 'cliente', titulo: 'Cliente', ocultarEnMovil: true },
    { clave: 'pago', titulo: 'Pago', ocultarEnMovil: true },
    { clave: 'metodo', titulo: 'Método' },
    { clave: 'estado', titulo: 'Envío' },
    { clave: 'numero_guia', titulo: 'Guía', ocultarEnMovil: true },
    { clave: 'acciones', titulo: '', alineacion: 'derecha' },
];

const seleccionado = ref<EnvioFila | null>(null);
const form = useForm({
    estado: '',
    paqueteria: '',
    numero_guia: '',
    url_rastreo: '',
});

function abrir(fila: EnvioFila): void {
    seleccionado.value = fila;
    form.defaults({
        estado: fila.transiciones[0]?.valor ?? '',
        paqueteria: fila.paqueteria ?? '',
        numero_guia: fila.numero_guia ?? '',
        url_rastreo: fila.url_rastreo ?? '',
    });
    form.reset();
    form.clearErrors();
}

function guardar(): void {
    if (!seleccionado.value) {
        return;
    }

    form.transform((d) => ({
        estado: d.estado,
        paqueteria: d.paqueteria || null,
        numero_guia: d.numero_guia || null,
        url_rastreo: d.url_rastreo || null,
    })).submit(update(seleccionado.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            seleccionado.value = null;
        },
    });
}
</script>

<template>
    <Head title="Envíos" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Envíos"
            descripcion="Envíos de pedidos de la tienda en línea. Marcar como entregado registra la entrega del pedido (reconoce la venta)."
        />

        <BarraFiltros
            :url="index.url()"
            :filtros="filtros"
            placeholder="Buscar por folio o guía"
        >
            <template #default="{ aplicar }">
                <SelectorFiltro
                    :model-value="filtros.estado"
                    :opciones="estados"
                    etiqueta="Filtrar por estado"
                    texto-todos="Todos los estados"
                    @update:model-value="(estado) => aplicar({ estado })"
                />
            </template>
        </BarraFiltros>

        <div class="px-0 md:px-6">
            <DataTable
                :columnas="columnas"
                :filas="envios.data"
                etiqueta="Envíos"
            >
                <template #celda-folio="{ fila }">
                    <Link
                        :href="pedidoShow(fila.pedido_id)"
                        class="font-mono font-medium hover:underline"
                        >{{ fila.folio }}</Link
                    >
                </template>
                <template #celda-estado="{ fila }">
                    <IndicadorEstado
                        :etiqueta="fila.estado_etiqueta"
                        :tono="
                            fila.estado === 'entregado'
                                ? 'exito'
                                : fila.estado === 'cancelado'
                                  ? 'peligro'
                                  : 'info'
                        "
                    />
                </template>
                <template #celda-numero_guia="{ fila }">
                    <span v-if="fila.numero_guia" class="font-mono"
                        >{{ fila.paqueteria }} · {{ fila.numero_guia }}</span
                    >
                    <span v-else class="text-muted-foreground">—</span>
                </template>
                <template #celda-acciones="{ fila }">
                    <Button
                        v-if="puedeGestionar && fila.transiciones.length"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="abrir(fila)"
                        >Actualizar</Button
                    >
                </template>
                <template #vacio>
                    <EstadoVacio
                        :icono="PackageCheck"
                        :titulo="
                            hayFiltros
                                ? 'Ningún envío coincide con los filtros'
                                : 'Aún no hay envíos'
                        "
                    />
                </template>
            </DataTable>
            <Paginacion :paginador="envios" />
        </div>

        <Dialog
            :open="seleccionado !== null"
            @update:open="
                (abierto) => {
                    if (!abierto) seleccionado = null;
                }
            "
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle
                        >Envío del pedido {{ seleccionado?.folio }}</DialogTitle
                    >
                    <DialogDescription
                        >Estado actual:
                        {{ seleccionado?.estado_etiqueta }}</DialogDescription
                    >
                </DialogHeader>
                <form
                    class="flex flex-col gap-4"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Nuevo estado"
                        :error="form.errors.estado"
                        requerido
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="form.estado"
                            :opciones="seleccionado?.transiciones ?? []"
                            etiqueta="Nuevo estado"
                            texto-todos="Selecciona…"
                        />
                    </CampoFormulario>
                    <template v-if="seleccionado?.tipo === 'paqueteria'">
                        <CampoFormulario
                            v-slot="{ id }"
                            etiqueta="Paquetería"
                            :error="form.errors.paqueteria"
                        >
                            <Input
                                :id="id"
                                v-model="form.paqueteria"
                                maxlength="80"
                                :class="claseInput"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id }"
                            etiqueta="Número de guía"
                            :error="form.errors.numero_guia"
                        >
                            <Input
                                :id="id"
                                v-model="form.numero_guia"
                                maxlength="80"
                                :class="claseInput"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id }"
                            etiqueta="URL de rastreo (https)"
                            :error="form.errors.url_rastreo"
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="form.url_rastreo"
                                type="url"
                                maxlength="500"
                                :class="claseInput"
                            />
                        </CampoFormulario>
                    </template>
                    <DialogFooter>
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="form.processing"
                        >
                            <Spinner v-if="form.processing" />
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
