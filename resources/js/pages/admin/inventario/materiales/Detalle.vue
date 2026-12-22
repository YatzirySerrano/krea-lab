<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    History,
    Pencil,
    SlidersHorizontal,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import {
    esNegativo,
    formatearCantidad,
    formatearCentavos,
    formatearCostoUnitario,
    formatearFechaCalendario,
} from '@/components/inventario/formato';
import { Button } from '@/components/ui/button';
import { show as ordenShow } from '@/routes/admin/compras/ordenes';
import { show as proveedorShow } from '@/routes/admin/compras/proveedores';
import { create as ajusteCreate } from '@/routes/admin/inventario/ajustes';
import {
    destroy,
    edit,
    index,
    show,
} from '@/routes/admin/inventario/materiales';
import { index as lotesIndex } from '@/routes/admin/inventario/lotes';
import { create as transferenciaCreate } from '@/routes/admin/inventario/transferencias';
import type {
    BreadcrumbItem,
    ColumnaTabla,
    OpcionSelector,
    Paginador,
} from '@/types';
import type {
    CostoHistorico,
    ExistenciaAlmacen,
    LoteDeArticulo,
    MaterialDetalle,
    MovimientoKardex,
    ProveedorDeArticulo,
} from '@/types/inventario';

const props = defineProps<{
    material: MaterialDetalle;
    existencias: ExistenciaAlmacen[];
    lotes: LoteDeArticulo[];
    kardex: Paginador<MovimientoKardex> | null;
    filtroAlmacen: string;
    almacenes: OpcionSelector[];
    proveedores: ProveedorDeArticulo[] | null;
    historialCostos: CostoHistorico[] | null;
    permisos: {
        gestionar: boolean;
        ajustar: boolean;
        transferir: boolean;
        gestionarLotes: boolean;
        verCostos: boolean;
    };
}>();

defineOptions({
    layout: (paginaProps: { material: { id: number; nombre: string } }) => ({
        breadcrumbs: [
            { title: 'Materiales', href: index() },
            {
                title: paginaProps.material.nombre,
                href: show(paginaProps.material.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

const consultaArticulo = computed(() => ({
    query: { articulo: props.material.articulo_inventario_id },
}));

function filtrarKardex(almacen: string): void {
    router.get(show.url(props.material.id), almacen === '' ? {} : { almacen }, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
}

const hayUbicaciones = computed(() =>
    props.existencias.some((fila) => fila.ubicacion !== null),
);

const columnasExistencias = computed<ColumnaTabla[]>(() => [
    { clave: 'almacen', titulo: 'Almacén' },
    ...(hayUbicaciones.value
        ? [{ clave: 'ubicacion', titulo: 'Ubicación' }]
        : []),
    ...(props.material.controla_lotes
        ? [
              { clave: 'lote', titulo: 'Lote' },
              {
                  clave: 'caducidad',
                  titulo: 'Caducidad',
                  ocultarEnMovil: true,
              },
          ]
        : []),
    { clave: 'cantidad', titulo: 'Existencia', alineacion: 'derecha' },
    { clave: 'reservada', titulo: 'Reservada', alineacion: 'derecha' },
    ...(props.permisos.verCostos
        ? [
              {
                  clave: 'valor_centavos',
                  titulo: 'Valor',
                  alineacion: 'derecha' as const,
              },
          ]
        : []),
]);

const columnasKardex = computed<ColumnaTabla[]>(() => [
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'tipo_etiqueta', titulo: 'Movimiento' },
    { clave: 'almacen', titulo: 'Almacén', ocultarEnMovil: true },
    ...(props.material.controla_lotes ||
    (props.kardex?.data ?? []).some((fila) => fila.ubicacion !== null)
        ? [
              {
                  clave: 'ubicacion_lote',
                  titulo: 'Ubicación / lote',
                  ocultarEnMovil: true,
              },
          ]
        : []),
    { clave: 'cantidad', titulo: 'Cantidad', alineacion: 'derecha' },
    {
        clave: 'saldo_almacen',
        titulo: 'Saldo almacén',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
    { clave: 'saldo_total', titulo: 'Saldo', alineacion: 'derecha' },
    ...(props.permisos.verCostos
        ? [
              {
                  clave: 'costo_unitario',
                  titulo: 'Costo unitario',
                  alineacion: 'derecha' as const,
                  ocultarEnMovil: true,
              },
              {
                  clave: 'costo_total_centavos',
                  titulo: 'Importe',
                  alineacion: 'derecha' as const,
                  ocultarEnMovil: true,
              },
          ]
        : []),
    { clave: 'motivo', titulo: 'Motivo', ocultarEnMovil: true },
]);

const columnasLotes: ColumnaTabla[] = [
    { clave: 'codigo', titulo: 'Lote' },
    { clave: 'fecha_fabricacion', titulo: 'Fabricación', ocultarEnMovil: true },
    { clave: 'fecha_caducidad', titulo: 'Caducidad' },
    { clave: 'existencia', titulo: 'Existencia', alineacion: 'derecha' },
    { clave: 'notas', titulo: 'Notas', ocultarEnMovil: true },
];

const columnasProveedores: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Proveedor' },
    { clave: 'sku_proveedor', titulo: 'SKU proveedor', ocultarEnMovil: true },
    {
        clave: 'costo_referencia',
        titulo: 'Costo de referencia',
        alineacion: 'derecha',
    },
    {
        clave: 'dias_entrega',
        titulo: 'Entrega (días)',
        alineacion: 'derecha',
        ocultarEnMovil: true,
    },
];

const columnasHistorial: ColumnaTabla[] = [
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'proveedor', titulo: 'Proveedor' },
    { clave: 'orden_folio', titulo: 'Orden', ocultarEnMovil: true },
    { clave: 'cantidad', titulo: 'Cantidad', alineacion: 'derecha' },
    {
        clave: 'costo_unitario',
        titulo: 'Costo unitario',
        alineacion: 'derecha',
    },
];

const dialogoEliminar = ref(false);
const eliminando = ref(false);

function eliminar(): void {
    router.visit(destroy(props.material.id), {
        onStart: () => {
            eliminando.value = true;
        },
        onFinish: () => {
            eliminando.value = false;
            dialogoEliminar.value = false;
        },
    });
}

const claseSeccion = 'rounded-md border bg-surface';
const claseEncabezado =
    'flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5';
</script>

<template>
    <Head :title="material.nombre" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="material.nombre">
            <template #default>
                <p class="text-compacto text-muted-foreground">
                    <span class="font-mono">{{ material.sku }}</span>
                    <template v-if="material.categoria">
                        · {{ material.categoria }}</template
                    >
                    · {{ material.unidad }}
                </p>
            </template>
            <template #acciones>
                <Button
                    v-if="permisos.ajustar && material.activo"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link :href="ajusteCreate(consultaArticulo)">
                        <SlidersHorizontal />
                        Registrar ajuste
                    </Link>
                </Button>
                <Button
                    v-if="permisos.transferir && material.activo"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link :href="transferenciaCreate(consultaArticulo)">
                        <ArrowLeftRight />
                        Transferir
                    </Link>
                </Button>
                <Button v-if="permisos.gestionar" as-child size="sm">
                    <Link :href="edit(material.id)">
                        <Pencil />
                        Editar
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <section :class="claseSeccion" aria-labelledby="seccion-resumen">
                <div :class="claseEncabezado">
                    <h2 id="seccion-resumen" class="text-compacto font-medium">
                        Resumen
                    </h2>
                    <IndicadorEstado
                        v-if="material.bajo_minimo && material.activo"
                        etiqueta="Bajo mínimo"
                        tono="advertencia"
                    />
                    <IndicadorEstado
                        v-else
                        :etiqueta="material.activo ? 'Activo' : 'Inactivo'"
                        :tono="material.activo ? 'exito' : 'neutro'"
                    />
                </div>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-6"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Existencia total
                        </dt>
                        <dd class="font-medium" data-numerico>
                            {{ formatearCantidad(material.existencia_total) }}
                            {{ material.unidad_clave }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Mínimo</dt>
                        <dd data-numerico>
                            {{ formatearCantidad(material.stock_minimo) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Máximo</dt>
                        <dd data-numerico>
                            {{ formatearCantidad(material.stock_maximo) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Lotes</dt>
                        <dd>
                            {{
                                material.controla_lotes
                                    ? 'Controla lotes'
                                    : 'Sin control de lotes'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Existencias negativas
                        </dt>
                        <dd>
                            {{
                                material.permite_negativo
                                    ? 'Permitidas'
                                    : 'No permitidas'
                            }}
                        </dd>
                    </div>
                    <template v-if="permisos.verCostos">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Costo promedio
                            </dt>
                            <dd data-numerico>
                                {{
                                    formatearCostoUnitario(
                                        material.costo_promedio,
                                    )
                                }}
                                / {{ material.unidad_clave }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Valor del inventario
                            </dt>
                            <dd class="font-medium" data-numerico>
                                {{
                                    formatearCentavos(
                                        material.valor_total_centavos,
                                    )
                                }}
                            </dd>
                        </div>
                    </template>
                    <div
                        v-if="material.marca || material.color"
                        class="sm:col-span-2"
                    >
                        <dt class="text-xs text-muted-foreground">
                            Marca / color
                        </dt>
                        <dd>
                            {{
                                [material.marca, material.color]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </dd>
                    </div>
                    <div v-if="material.descripcion" class="sm:col-span-3">
                        <dt class="text-xs text-muted-foreground">
                            Descripción
                        </dt>
                        <dd class="whitespace-pre-line">
                            {{ material.descripcion }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-almacenes">
                <div :class="claseEncabezado">
                    <h2
                        id="seccion-almacenes"
                        class="text-compacto font-medium"
                    >
                        Existencias por almacén
                    </h2>
                    <p
                        v-if="material.controla_lotes"
                        class="text-xs text-muted-foreground"
                    >
                        Controla lotes: cada fila es un lote en un almacén o
                        ubicación.
                    </p>
                </div>
                <DataTable
                    :columnas="columnasExistencias"
                    :filas="existencias"
                    :clave-fila="
                        (fila) =>
                            `${fila.almacen_id}|${fila.ubicacion ?? ''}|${fila.lote ?? ''}`
                    "
                    etiqueta="Existencias por almacén"
                    titulo-vacio="Sin existencias registradas"
                    descripcion-vacia="Registra un inventario inicial o recibe una compra."
                >
                    <template #celda-almacen="{ fila }">
                        {{ fila.almacen }}
                        <span
                            v-if="!fila.almacen_activo"
                            class="ml-1 text-xs text-muted-foreground"
                            >(inactivo)</span
                        >
                    </template>
                    <template #celda-cantidad="{ fila }">
                        <span
                            :class="
                                esNegativo(fila.cantidad)
                                    ? 'text-danger-foreground'
                                    : ''
                            "
                            >{{ formatearCantidad(fila.cantidad) }}</span
                        >
                    </template>
                    <template #celda-ubicacion="{ fila }">
                        <span class="font-mono text-xs">{{
                            fila.ubicacion ?? '—'
                        }}</span>
                    </template>
                    <template #celda-lote="{ fila }">
                        <span class="font-mono text-xs">{{
                            fila.lote ?? '—'
                        }}</span>
                    </template>
                    <template #celda-caducidad="{ fila }">
                        {{ fila.caducidad ?? '—' }}
                    </template>
                    <template #celda-reservada="{ fila }">
                        {{ formatearCantidad(fila.reservada) }}
                    </template>
                    <template #celda-valor_centavos="{ fila }">
                        {{ formatearCentavos(fila.valor_centavos) }}
                    </template>
                </DataTable>
            </section>

            <section
                v-if="material.controla_lotes"
                :class="claseSeccion"
                aria-labelledby="seccion-lotes"
            >
                <div :class="claseEncabezado">
                    <h2 id="seccion-lotes" class="text-compacto font-medium">
                        Lotes
                    </h2>
                    <Link
                        :href="lotesIndex({ query: { buscar: material.sku } })"
                        class="text-xs text-muted-foreground hover:underline"
                        >{{
                            permisos.gestionarLotes
                                ? 'Gestionar lotes'
                                : 'Ver en lotes'
                        }}</Link
                    >
                </div>
                <DataTable
                    :columnas="columnasLotes"
                    :filas="lotes"
                    etiqueta="Lotes del material"
                    titulo-vacio="Sin lotes registrados"
                    descripcion-vacia="Los lotes se registran al recibir compras o capturar entradas."
                >
                    <template #celda-codigo="{ fila }">
                        <span class="font-mono text-xs">{{ fila.codigo }}</span>
                    </template>
                    <template #celda-fecha_fabricacion="{ fila }">
                        {{ formatearFechaCalendario(fila.fecha_fabricacion) }}
                    </template>
                    <template #celda-fecha_caducidad="{ fila }">
                        {{ formatearFechaCalendario(fila.fecha_caducidad) }}
                    </template>
                    <template #celda-existencia="{ fila }">
                        {{ formatearCantidad(fila.existencia) }}
                    </template>
                    <template #celda-notas="{ fila }">
                        <span
                            class="block max-w-xs truncate"
                            :title="fila.notas ?? undefined"
                            >{{ fila.notas ?? '—' }}</span
                        >
                    </template>
                </DataTable>
            </section>

            <section
                v-if="kardex"
                :class="claseSeccion"
                aria-labelledby="seccion-kardex"
            >
                <div :class="claseEncabezado">
                    <div>
                        <h2
                            id="seccion-kardex"
                            class="text-compacto font-medium"
                        >
                            Kárdex
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Más reciente primero. «Saldo» es el acumulado del
                            artículo (o del almacén filtrado) después de cada
                            movimiento.
                        </p>
                    </div>
                    <SelectorFiltro
                        :model-value="filtroAlmacen"
                        :opciones="almacenes"
                        etiqueta="Filtrar kárdex por almacén"
                        texto-todos="Todos los almacenes"
                        @update:model-value="filtrarKardex"
                    />
                </div>
                <DataTable
                    :columnas="columnasKardex"
                    :filas="kardex.data"
                    etiqueta="Kárdex del material"
                >
                    <template #celda-cantidad="{ fila }">
                        <span
                            :class="
                                esNegativo(fila.cantidad)
                                    ? 'text-danger-foreground'
                                    : 'text-success-foreground'
                            "
                            >{{ esNegativo(fila.cantidad) ? '' : '+'
                            }}{{ formatearCantidad(fila.cantidad) }}</span
                        >
                    </template>
                    <template #celda-ubicacion_lote="{ fila }">
                        <span class="font-mono text-xs">{{
                            [fila.ubicacion, fila.lote]
                                .filter(Boolean)
                                .join(' · ') || '—'
                        }}</span>
                    </template>
                    <template #celda-saldo_almacen="{ fila }">
                        {{ formatearCantidad(fila.saldo_almacen) }}
                    </template>
                    <template #celda-saldo_total="{ fila }">
                        <span class="font-medium">{{
                            formatearCantidad(fila.saldo_total)
                        }}</span>
                    </template>
                    <template #celda-costo_unitario="{ fila }">
                        {{ formatearCostoUnitario(fila.costo_unitario) }}
                    </template>
                    <template #celda-costo_total_centavos="{ fila }">
                        {{ formatearCentavos(fila.costo_total_centavos) }}
                    </template>
                    <template #celda-motivo="{ fila }">
                        <span
                            class="block max-w-xs truncate"
                            :title="fila.motivo ?? undefined"
                            >{{ fila.motivo ?? '—' }}</span
                        >
                        <span
                            v-if="fila.usuario"
                            class="block text-xs text-muted-foreground"
                            >{{ fila.usuario }}</span
                        >
                    </template>
                    <template #vacio>
                        <EstadoVacio
                            :icono="History"
                            titulo="Sin movimientos"
                            descripcion="Los ajustes, transferencias y recepciones aparecerán aquí."
                        />
                    </template>
                </DataTable>
                <Paginacion :paginador="kardex" />
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section
                    v-if="proveedores"
                    :class="claseSeccion"
                    aria-labelledby="seccion-proveedores"
                >
                    <div :class="claseEncabezado">
                        <h2
                            id="seccion-proveedores"
                            class="text-compacto font-medium"
                        >
                            Proveedores que lo surten
                        </h2>
                    </div>
                    <DataTable
                        :columnas="columnasProveedores"
                        :filas="proveedores"
                        etiqueta="Proveedores del material"
                        titulo-vacio="Sin proveedores asignados"
                        descripcion-vacia="Asígnalo desde el detalle de un proveedor."
                    >
                        <template #celda-nombre="{ fila }">
                            <Link
                                :href="proveedorShow(fila.id)"
                                class="hover:underline"
                                >{{ fila.nombre }}</Link
                            >
                            <span
                                v-if="fila.es_preferido"
                                class="ml-1 text-xs text-muted-foreground"
                                >Preferido</span
                            >
                        </template>
                        <template #celda-sku_proveedor="{ fila }">
                            <span class="font-mono text-xs">{{
                                fila.sku_proveedor ?? '—'
                            }}</span>
                        </template>
                        <template #celda-costo_referencia="{ fila }">
                            {{ formatearCostoUnitario(fila.costo_referencia) }}
                        </template>
                    </DataTable>
                </section>

                <section
                    v-if="historialCostos"
                    :class="claseSeccion"
                    aria-labelledby="seccion-historial"
                >
                    <div :class="claseEncabezado">
                        <h2
                            id="seccion-historial"
                            class="text-compacto font-medium"
                        >
                            Últimos costos de compra
                        </h2>
                    </div>
                    <DataTable
                        :columnas="columnasHistorial"
                        :filas="historialCostos"
                        etiqueta="Historial de costos de compra"
                        titulo-vacio="Sin compras recibidas"
                    >
                        <template #celda-proveedor="{ fila }">
                            <Link
                                :href="proveedorShow(fila.proveedor_id)"
                                class="hover:underline"
                                >{{ fila.proveedor }}</Link
                            >
                        </template>
                        <template #celda-orden_folio="{ fila }">
                            <Link
                                :href="ordenShow(fila.orden_id)"
                                class="font-mono text-xs hover:underline"
                                >{{ fila.orden_folio }}</Link
                            >
                        </template>
                        <template #celda-cantidad="{ fila }">
                            {{ formatearCantidad(fila.cantidad) }}
                        </template>
                        <template #celda-costo_unitario="{ fila }">
                            {{ formatearCostoUnitario(fila.costo_unitario) }}
                        </template>
                    </DataTable>
                </section>
            </div>

            <div v-if="permisos.gestionar && material.activo">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                    @click="dialogoEliminar = true"
                >
                    Eliminar material
                </Button>
            </div>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoEliminar"
            titulo="¿Eliminar material?"
            descripcion="Si el material tiene movimientos, existencias o compras, se desactivará en lugar de eliminarse."
            texto-confirmar="Eliminar"
            tono="peligro"
            :procesando="eliminando"
            @confirmar="eliminar"
        />
    </div>
</template>
