<script setup lang="ts">
import { Deferred, Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, ClipboardList } from '@lucide/vue';
import { computed } from 'vue';
import EsqueletoTabla from '@/components/admin/EsqueletoTabla.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import SelectorRango from '@/components/finanzas/SelectorRango.vue';
import Indicador from '@/components/reportes/Indicador.vue';
import { usePermisos } from '@/composables/usePermisos';
import { filtrarNavegacion, navegacionAdmin } from '@/lib/navegacionAdmin';
import { panel } from '@/routes/admin';
import { index as pedidosIndex } from '@/routes/admin/comercial/pedidos';
import { index as documentosIndex } from '@/routes/admin/finanzas/documentos';
import { flujo } from '@/routes/admin/finanzas/reportes';
import { index as existenciasIndex } from '@/routes/admin/inventario/existencias';
import { index as maquinasIndex } from '@/routes/admin/maquinaria/maquinas';
import { index as devolucionesIndex } from '@/routes/admin/posventa/devoluciones';
import { index as garantiasIndex } from '@/routes/admin/posventa/garantias';
import { tablero as produccionTablero } from '@/routes/admin/produccion';
import { index as sesionesIndex } from '@/routes/admin/punto-venta/sesiones';
import { show as reporteShow } from '@/routes/admin/reportes';
import type { RangoDias } from '@/types/finanzas';
import type {
    TableroFinanzas,
    TableroInventario,
    TableroOperacion,
    TableroVentas,
} from '@/types/reportes';

const props = defineProps<{
    rango: RangoDias;
    anterior: RangoDias;
    secciones: {
        ventas: boolean;
        margen: boolean;
        finanzas: boolean;
        inventario: boolean;
        valor_inventario: boolean;
        operacion: boolean;
    };
    ventas?: TableroVentas | null;
    finanzas?: TableroFinanzas | null;
    inventario?: TableroInventario | null;
    operacion?: TableroOperacion | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Panel', href: panel() }],
    },
});

const page = usePage();
const { puede } = usePermisos();

const nombre = computed(() => page.props.auth.user?.name ?? '');

const accesos = computed(() =>
    filtrarNavegacion(navegacionAdmin, puede).flatMap((grupo) =>
        grupo.elementos
            .filter((elemento) => elemento.href !== panel.url())
            .map((elemento) => ({ ...elemento, grupo: grupo.titulo })),
    ),
);

const hayIndicadores = computed(
    () =>
        props.secciones.ventas ||
        props.secciones.finanzas ||
        props.secciones.inventario ||
        props.secciones.valor_inventario ||
        props.secciones.operacion,
);

const formatoEntero = new Intl.NumberFormat('es-MX');

function fecha(dia: string): string {
    const [anio, mes, diaMes] = dia.split('-');

    return `${diaMes}/${mes}/${anio}`;
}

const textoAnterior = computed(
    () =>
        `Comparado con ${fecha(props.anterior.desde)} – ${fecha(props.anterior.hasta)}`,
);

const verReportes = computed(() => puede('reportes.ventas.consultar'));

const claseSeccion = 'rounded-md border bg-surface';
const claseTitulo =
    'flex items-center justify-between border-b px-4 py-2.5 text-compacto font-medium';
</script>

<template>
    <Head title="Panel" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="nombre ? `Hola, ${nombre}` : 'Panel'"
            descripcion="Resumen operativo de KREA LAB. Las cifras de periodo usan días comerciales de Ciudad de México."
        >
            <template v-if="hayIndicadores" #acciones>
                <SelectorRango :url="panel.url()" :rango="rango" />
            </template>
        </PageHeader>

        <div class="grid gap-6 px-4 py-6 md:px-6 lg:grid-cols-3">
            <div class="flex flex-col gap-6 lg:col-span-2">
                <section
                    v-if="secciones.ventas"
                    :class="claseSeccion"
                    aria-labelledby="panel-ventas"
                >
                    <h2 id="panel-ventas" :class="claseTitulo">
                        Ventas y cobranza
                        <span class="text-xs font-normal text-muted-foreground">
                            {{ textoAnterior }}
                        </span>
                    </h2>
                    <Deferred data="ventas">
                        <template #fallback>
                            <EsqueletoTabla
                                :filas="1"
                                :columnas="3"
                                etiqueta="Calculando ventas"
                            />
                        </template>
                        <dl
                            v-if="ventas"
                            class="grid gap-x-6 gap-y-4 p-4 sm:grid-cols-3"
                        >
                            <Indicador
                                titulo="Ventas netas"
                                :valor="
                                    formatearCentavos(
                                        ventas.ventas_netas.actual,
                                    )
                                "
                                :comparacion="ventas.ventas_netas"
                                :href="
                                    verReportes
                                        ? reporteShow.url('ventas-por-canal', {
                                              query: rango,
                                          })
                                        : null
                                "
                            />
                            <Indicador
                                titulo="Cobros a clientes"
                                :valor="formatearCentavos(ventas.cobros.actual)"
                                :comparacion="ventas.cobros"
                                :href="
                                    verReportes
                                        ? reporteShow.url('cobros-por-metodo', {
                                              query: rango,
                                          })
                                        : null
                                "
                            />
                            <Indicador
                                v-if="ventas.utilidad_bruta"
                                titulo="Utilidad bruta"
                                :valor="
                                    formatearCentavos(
                                        ventas.utilidad_bruta.actual,
                                    )
                                "
                                :comparacion="ventas.utilidad_bruta"
                                :detalle="
                                    ventas.margen_bruto_porcentaje
                                        ? `Margen ${ventas.margen_bruto_porcentaje} %`
                                        : null
                                "
                            />
                        </dl>
                    </Deferred>
                </section>

                <section
                    v-if="secciones.finanzas"
                    :class="claseSeccion"
                    aria-labelledby="panel-finanzas"
                >
                    <h2 id="panel-finanzas" :class="claseTitulo">
                        Saldos y flujo
                        <span class="text-xs font-normal text-muted-foreground"
                            >Saldos al momento</span
                        >
                    </h2>
                    <Deferred data="finanzas">
                        <template #fallback>
                            <EsqueletoTabla
                                :filas="1"
                                :columnas="4"
                                etiqueta="Calculando saldos"
                            />
                        </template>
                        <dl
                            v-if="finanzas"
                            class="grid gap-x-6 gap-y-4 p-4 sm:grid-cols-2 xl:grid-cols-4"
                        >
                            <Indicador
                                titulo="Por cobrar"
                                :valor="
                                    formatearCentavos(
                                        finanzas.cuentas_por_cobrar,
                                    )
                                "
                                :detalle="`Vencido: ${formatearCentavos(finanzas.cuentas_por_cobrar_vencidas)}`"
                                :href="
                                    documentosIndex.url({
                                        query: { naturaleza: 'por_cobrar' },
                                    })
                                "
                            />
                            <Indicador
                                titulo="Por pagar"
                                :valor="
                                    formatearCentavos(
                                        finanzas.cuentas_por_pagar,
                                    )
                                "
                                :detalle="`Vencido: ${formatearCentavos(finanzas.cuentas_por_pagar_vencidas)}`"
                                :href="
                                    documentosIndex.url({
                                        query: { naturaleza: 'por_pagar' },
                                    })
                                "
                            />
                            <Indicador
                                titulo="Anticipos de clientes"
                                :valor="formatearCentavos(finanzas.anticipos)"
                                detalle="Cobrado aún no entregado"
                            />
                            <Indicador
                                titulo="Flujo neto del periodo"
                                :valor="
                                    formatearCentavos(
                                        finanzas.flujo_neto.actual,
                                    )
                                "
                                :comparacion="finanzas.flujo_neto"
                                :href="flujo.url({ query: rango })"
                            />
                        </dl>
                    </Deferred>
                </section>

                <section
                    v-if="secciones.inventario || secciones.valor_inventario"
                    :class="claseSeccion"
                    aria-labelledby="panel-inventario"
                >
                    <h2 id="panel-inventario" :class="claseTitulo">
                        Inventario
                    </h2>
                    <Deferred data="inventario">
                        <template #fallback>
                            <EsqueletoTabla
                                :filas="1"
                                :columnas="2"
                                etiqueta="Calculando inventario"
                            />
                        </template>
                        <dl
                            v-if="inventario"
                            class="grid gap-x-6 gap-y-4 p-4 sm:grid-cols-2"
                        >
                            <Indicador
                                v-if="inventario.bajo_minimo !== null"
                                titulo="Artículos bajo mínimo"
                                :valor="
                                    formatoEntero.format(inventario.bajo_minimo)
                                "
                                :detalle="
                                    inventario.bajo_minimo === 0
                                        ? 'Ningún artículo por debajo de su mínimo'
                                        : 'Existencia total menor al mínimo'
                                "
                                :href="
                                    existenciasIndex.url({
                                        query: { bajo_minimo: '1' },
                                    })
                                "
                            />
                            <Indicador
                                v-if="inventario.valor_centavos !== null"
                                titulo="Inventario a costo"
                                :valor="
                                    formatearCentavos(inventario.valor_centavos)
                                "
                                detalle="Incluye producción en proceso"
                            />
                        </dl>
                    </Deferred>
                </section>

                <section
                    v-if="secciones.operacion"
                    :class="claseSeccion"
                    aria-labelledby="panel-operacion"
                >
                    <h2 id="panel-operacion" :class="claseTitulo">
                        Operación
                        <span class="text-xs font-normal text-muted-foreground"
                            >Situación actual</span
                        >
                    </h2>
                    <Deferred data="operacion">
                        <template #fallback>
                            <EsqueletoTabla
                                :filas="2"
                                :columnas="3"
                                etiqueta="Calculando operación"
                            />
                        </template>
                        <div v-if="operacion" class="flex flex-col gap-4 p-4">
                            <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-3">
                                <Indicador
                                    v-if="operacion.pedidos"
                                    titulo="Pedidos por entregar"
                                    :valor="
                                        formatoEntero.format(
                                            operacion.pedidos.por_entregar,
                                        )
                                    "
                                    detalle="Confirmados sin entregar por completo"
                                    :href="
                                        pedidosIndex.url({
                                            query: { estado: 'confirmado' },
                                        })
                                    "
                                />
                                <Indicador
                                    v-if="operacion.produccion"
                                    titulo="Producción en cola"
                                    :valor="
                                        formatoEntero.format(
                                            operacion.produccion.en_cola,
                                        )
                                    "
                                    :detalle="`En proceso: ${operacion.produccion.en_proceso} · pausadas: ${operacion.produccion.pausadas} · en calidad: ${operacion.produccion.control_calidad}`"
                                    :href="produccionTablero.url()"
                                />
                                <Indicador
                                    v-if="operacion.maquinas"
                                    titulo="Máquinas en mantenimiento"
                                    :valor="
                                        formatoEntero.format(
                                            operacion.maquinas.en_mantenimiento,
                                        )
                                    "
                                    :detalle="`Fuera de servicio: ${operacion.maquinas.fuera_de_servicio}`"
                                    :href="maquinasIndex.url()"
                                />
                                <Indicador
                                    v-if="
                                        operacion.devoluciones_abiertas !==
                                        undefined
                                    "
                                    titulo="Devoluciones abiertas"
                                    :valor="
                                        formatoEntero.format(
                                            operacion.devoluciones_abiertas,
                                        )
                                    "
                                    :href="devolucionesIndex.url()"
                                />
                                <Indicador
                                    v-if="
                                        operacion.reclamaciones_abiertas !==
                                        undefined
                                    "
                                    titulo="Garantías en atención"
                                    :valor="
                                        formatoEntero.format(
                                            operacion.reclamaciones_abiertas,
                                        )
                                    "
                                    :href="garantiasIndex.url()"
                                />
                                <Indicador
                                    v-if="
                                        operacion.sesiones_caja_abiertas !==
                                        undefined
                                    "
                                    titulo="Cajas abiertas"
                                    :valor="
                                        formatoEntero.format(
                                            operacion.sesiones_caja_abiertas,
                                        )
                                    "
                                    :href="sesionesIndex.url()"
                                />
                            </dl>
                            <table
                                v-if="operacion.pedidos"
                                class="w-full text-compacto"
                            >
                                <caption
                                    class="pb-1 text-left text-xs text-muted-foreground"
                                >
                                    Pedidos creados en el periodo por estado
                                </caption>
                                <tbody>
                                    <tr
                                        v-for="fila in operacion.pedidos
                                            .del_periodo"
                                        :key="fila.estado"
                                        class="border-b last:border-b-0"
                                    >
                                        <th
                                            scope="row"
                                            class="py-1.5 text-left font-normal"
                                        >
                                            {{ fila.etiqueta }}
                                        </th>
                                        <td
                                            class="py-1.5 text-right tabular-nums"
                                        >
                                            {{
                                                formatoEntero.format(fila.total)
                                            }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </Deferred>
                </section>

                <section
                    v-if="!hayIndicadores"
                    :class="claseSeccion"
                    aria-labelledby="panel-sin-indicadores"
                >
                    <h2 id="panel-sin-indicadores" :class="claseTitulo">
                        Operación
                    </h2>
                    <EstadoVacio
                        :icono="ClipboardList"
                        titulo="Sin indicadores para tu rol"
                        descripcion="Tus permisos no incluyen indicadores de ventas, finanzas, inventario ni operación. Usa los accesos disponibles."
                    />
                </section>
            </div>

            <section
                v-if="accesos.length > 0"
                class="self-start rounded-md border bg-surface"
                aria-labelledby="panel-accesos"
            >
                <h2
                    id="panel-accesos"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Accesos disponibles
                </h2>
                <ul class="divide-y">
                    <li v-for="acceso in accesos" :key="acceso.href">
                        <Link
                            :href="acceso.href"
                            class="group flex items-center gap-3 px-4 py-2.5 text-compacto transition-colors duration-(--duracion-rapida) outline-none hover:bg-accent focus-visible:bg-accent"
                        >
                            <component
                                :is="acceso.icono"
                                class="size-4 text-muted-foreground"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium">{{
                                    acceso.titulo
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ acceso.grupo }}</span
                                >
                            </span>
                            <ArrowRight
                                class="size-4 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100"
                            />
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
