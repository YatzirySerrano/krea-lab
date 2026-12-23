<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Printer } from '@lucide/vue';
import { computed, ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import {
    formatearCantidad,
    formatearCentavos,
    formatearCostoUnitario,
} from '@/components/inventario/formato';
import {
    ahoraLocal,
    claseEncabezadoSeccion,
    claseInput,
    claseSeccion,
    claseSelect,
    formatearHoras,
    formatearMinutos,
} from '@/components/maquinaria/presentacion';
import {
    etiquetasCosto,
    etiquetasVarianza,
    tonoEstadoOrden,
} from '@/components/produccion/ordenes';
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
import { Textarea } from '@/components/ui/textarea';
import {
    calidad,
    cancelar,
    consumo,
    dividir,
    hoja,
    index,
    iniciar,
    liberar,
    maquina as asignarMaquina,
    pausar,
    planificar,
    reanudar,
    retrabajo,
    show,
    terminar,
} from '@/routes/admin/produccion/ordenes';
import {
    anular as anularTiempo,
    store as registrarTiempo,
} from '@/routes/admin/produccion/tiempos';
import type { ColumnaTabla } from '@/types';
import type {
    ConsumoOrdenProduccion,
    CostosOrdenProduccion,
    EstadoOrdenProduccion,
    EventoOrdenProduccion,
    OpcionId,
    OperacionCongelada,
    OrdenProduccionResumen,
    PermisosOrdenProduccion,
    TiempoOrdenProduccion,
} from '@/types/produccion';

const props = defineProps<{
    orden: OrdenProduccionResumen;
    consumos: ConsumoOrdenProduccion[];
    tiempos: TiempoOrdenProduccion[];
    eventos: EventoOrdenProduccion[];
    operaciones: OperacionCongelada[];
    costos: CostosOrdenProduccion | null;
    transiciones: EstadoOrdenProduccion[];
    maquinas: OpcionId[];
    empleados: OpcionId[];
    permisos: PermisosOrdenProduccion;
}>();

defineOptions({
    layout: (paginaProps: { orden: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Órdenes de producción', href: index() },
            {
                title: paginaProps.orden.folio,
                href: show(paginaProps.orden.id),
            },
        ],
    }),
});

const estado = computed(() => props.orden.estado);
const enProceso = computed(() =>
    ['en_proceso', 'pausada', 'control_calidad'].includes(estado.value),
);
const puedeCancelar = computed(
    () =>
        props.transiciones.includes('cancelada') &&
        (enProceso.value
            ? props.permisos.cancelarEnProceso
            : props.permisos.cancelar || props.permisos.cancelarEnProceso),
);
const admiteMaquina = computed(() =>
    ['borrador', 'planificada', 'en_cola'].includes(estado.value),
);

/* Acciones sin captura */

const accion = useForm({});

function ejecutar(
    ruta: (orden: number) => { url: string; method: 'post' },
): void {
    accion.submit(ruta(props.orden.id), { preserveScroll: true });
}

/* Diálogos con captura */

type Dialogo =
    | 'pausar'
    | 'maquina'
    | 'tiempo'
    | 'consumo'
    | 'calidad'
    | 'terminar'
    | 'cancelar'
    | 'dividir'
    | 'retrabajo'
    | 'anular'
    | null;

const dialogo = ref<Dialogo>(null);
const abierto = computed({
    get: () => dialogo.value !== null,
    set: (valor: boolean) => {
        if (!valor) {
            dialogo.value = null;
        }
    },
});

const formulario = useForm({
    motivo: '',
    maquina_id: '',
    cantidad: '',
    cantidad_producida: '',
    cantidad_aprobada: '',
    motivo_rechazo: '',
    consumos: {} as Record<number, string>,
    recuperable: {} as Record<number, string>,
});

const formularioTiempo = useForm({
    tipo: 'maquina' as 'maquina' | 'mano_obra',
    inicio: '',
    fin: '',
    operacion_receta_id: '',
    empleado_id: '',
    notas: '',
});

const tiempoAnulado = ref<TiempoOrdenProduccion | null>(null);

function abrir(tipo: Exclude<Dialogo, null>): void {
    formulario.reset();
    formulario.clearErrors();
    formulario.maquina_id = props.orden.maquina
        ? String(props.orden.maquina.id)
        : '';
    formulario.cantidad_producida = props.orden.cantidad_planeada;
    formulario.cantidad_aprobada = props.orden.cantidad_producida;
    formulario.consumos = Object.fromEntries(
        props.consumos.map((c) => [
            c.id,
            c.cantidad_real ?? c.cantidad_estimada,
        ]),
    );
    formulario.recuperable = Object.fromEntries(
        props.consumos.map((c) => [c.id, '']),
    );
    dialogo.value = tipo;
}

function abrirTiempo(): void {
    formularioTiempo.reset();
    formularioTiempo.clearErrors();
    formularioTiempo.inicio = ahoraLocal(-60);
    formularioTiempo.fin = ahoraLocal();
    formularioTiempo.operacion_receta_id = props.operaciones[0]
        ? String(props.operaciones[0].id)
        : '';
    dialogo.value = 'tiempo';
}

function abrirAnulacion(tiempo: TiempoOrdenProduccion): void {
    tiempoAnulado.value = tiempo;
    abrir('anular');
}

const alTerminar = {
    preserveScroll: true,
    onSuccess: () => {
        dialogo.value = null;
    },
};

function enviar(): void {
    const id = props.orden.id;

    switch (dialogo.value) {
        case 'pausar':
            formulario
                .transform((d) => ({ motivo: d.motivo }))
                .submit(pausar(id), alTerminar);
            break;
        case 'maquina':
            formulario
                .transform((d) => ({ maquina_id: d.maquina_id }))
                .submit(asignarMaquina(id), alTerminar);
            break;
        case 'consumo':
            formulario
                .transform((d) => ({ consumos: d.consumos }))
                .submit(consumo(id), alTerminar);
            break;
        case 'calidad':
            formulario
                .transform((d) => ({
                    cantidad_producida: d.cantidad_producida,
                    consumos: d.consumos,
                }))
                .submit(calidad(id), alTerminar);
            break;
        case 'terminar':
            formulario
                .transform((d) => ({
                    cantidad_aprobada: d.cantidad_aprobada,
                    motivo_rechazo: d.motivo_rechazo || null,
                }))
                .submit(terminar(id), alTerminar);
            break;
        case 'cancelar':
            formulario
                .transform((d) => ({
                    motivo: d.motivo,
                    recuperable: d.recuperable,
                }))
                .submit(cancelar(id), alTerminar);
            break;
        case 'dividir':
            formulario
                .transform((d) => ({ cantidad: d.cantidad }))
                .submit(dividir(id), alTerminar);
            break;
        case 'retrabajo':
            formulario
                .transform((d) => ({ cantidad: d.cantidad }))
                .submit(retrabajo(id), alTerminar);
            break;
        case 'anular':
            if (tiempoAnulado.value) {
                formulario
                    .transform((d) => ({ motivo: d.motivo }))
                    .submit(
                        anularTiempo({
                            orden: id,
                            tiempo: tiempoAnulado.value.id,
                        }),
                        alTerminar,
                    );
            }

            break;
        case 'tiempo':
            formularioTiempo
                .transform((d) => ({
                    ...d,
                    operacion_receta_id:
                        d.tipo === 'maquina' ? d.operacion_receta_id : null,
                    empleado_id:
                        d.tipo === 'mano_obra' ? d.empleado_id || null : null,
                }))
                .submit(registrarTiempo(id), alTerminar);
            break;
    }
}

const titulosDialogo: Record<Exclude<Dialogo, null>, string> = {
    pausar: 'Pausar orden',
    maquina: 'Asignar máquina',
    tiempo: 'Registrar tiempo',
    consumo: 'Registrar consumo real',
    calidad: 'Enviar a control de calidad',
    terminar: 'Terminar orden',
    cancelar: 'Cancelar orden',
    dividir: 'Dividir orden',
    retrabajo: 'Orden de retrabajo',
    anular: 'Anular tiempo',
};

/* Tablas */

const columnasConsumo = computed<ColumnaTabla[]>(() => [
    { clave: 'articulo', titulo: 'Componente' },
    { clave: 'estimada', titulo: 'Estimado', alineacion: 'derecha' },
    { clave: 'real', titulo: 'Real', alineacion: 'derecha' },
    ...(props.permisos.verCostos
        ? [
              {
                  clave: 'costo',
                  titulo: 'Costo consumido',
                  alineacion: 'derecha' as const,
              },
          ]
        : []),
]);

const columnasTiempo: ColumnaTabla[] = [
    { clave: 'tipo', titulo: 'Tipo' },
    { clave: 'detalle', titulo: 'Detalle', ocultarEnMovil: true },
    { clave: 'periodo', titulo: 'Periodo', ocultarEnMovil: true },
    { clave: 'minutos', titulo: 'Duración', alineacion: 'derecha' },
    { clave: 'acciones', titulo: 'Acciones', alineacion: 'derecha' },
];

const filasCosto = computed(() =>
    props.costos
        ? Object.keys(etiquetasCosto).map((clave) => ({
              clave,
              etiqueta: etiquetasCosto[clave],
              estimado: props.costos?.estimado[clave] ?? 0,
              real: props.costos?.real[clave] ?? null,
          }))
        : [],
);

function formatearImporte(valor: number | null | undefined): string {
    return valor === null || valor === undefined
        ? 'Sin tarifa'
        : formatearCentavos(valor);
}
</script>

<template>
    <Head :title="`Orden ${orden.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="`Orden ${orden.folio}`"
            :descripcion="`${orden.producto}${orden.variante ? ` · ${orden.variante}` : ''} · ${orden.origen_etiqueta}${orden.pedido ? ` del pedido ${orden.pedido.folio}` : ''}`"
        >
            <template #acciones>
                <div class="flex flex-wrap items-center gap-2">
                    <IndicadorEstado
                        :etiqueta="orden.estado_etiqueta"
                        :tono="tonoEstadoOrden(orden.estado)"
                    />
                    <Button as-child size="sm" variant="outline">
                        <a :href="hoja.url(orden.id)" target="_blank">
                            <Printer />
                            Hoja de trabajo
                        </a>
                    </Button>
                    <template v-if="permisos.planificar">
                        <Button
                            v-if="estado === 'borrador'"
                            size="sm"
                            :disabled="accion.processing"
                            @click="ejecutar(planificar)"
                            >Planificar</Button
                        >
                        <Button
                            v-if="estado === 'planificada'"
                            size="sm"
                            :disabled="accion.processing"
                            @click="ejecutar(liberar)"
                            >Liberar</Button
                        >
                        <Button
                            v-if="admiteMaquina"
                            size="sm"
                            variant="outline"
                            @click="abrir('maquina')"
                            >Asignar máquina</Button
                        >
                        <Button
                            v-if="
                                ['terminada', 'rechazada'].includes(estado) &&
                                Number(orden.cantidad_rechazada) > 0
                            "
                            size="sm"
                            variant="outline"
                            @click="abrir('retrabajo')"
                            >Retrabajo</Button
                        >
                    </template>
                    <Button
                        v-if="permisos.dividir && estado === 'borrador'"
                        size="sm"
                        variant="outline"
                        @click="abrir('dividir')"
                        >Dividir</Button
                    >
                    <template v-if="permisos.ejecutar">
                        <Button
                            v-if="estado === 'en_cola'"
                            size="sm"
                            :disabled="accion.processing"
                            @click="ejecutar(iniciar)"
                            >Iniciar</Button
                        >
                        <Button
                            v-if="estado === 'pausada'"
                            size="sm"
                            :disabled="accion.processing"
                            @click="ejecutar(reanudar)"
                            >Reanudar</Button
                        >
                        <template v-if="estado === 'en_proceso'">
                            <Button size="sm" @click="abrirTiempo"
                                >Registrar tiempo</Button
                            >
                            <Button
                                size="sm"
                                variant="outline"
                                @click="abrir('consumo')"
                                >Consumo real</Button
                            >
                            <Button
                                size="sm"
                                variant="outline"
                                @click="abrir('pausar')"
                                >Pausar</Button
                            >
                            <Button
                                size="sm"
                                variant="outline"
                                @click="abrir('calidad')"
                                >Enviar a calidad</Button
                            >
                        </template>
                        <Button
                            v-if="estado === 'control_calidad'"
                            size="sm"
                            @click="abrir('terminar')"
                            >Terminar</Button
                        >
                    </template>
                    <Button
                        v-if="puedeCancelar"
                        size="sm"
                        variant="outline"
                        class="text-danger"
                        @click="abrir('cancelar')"
                        >Cancelar orden</Button
                    >
                </div>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4 px-0 pb-8 md:px-6">
            <section :class="claseSeccion" aria-labelledby="seccion-datos">
                <div :class="claseEncabezadoSeccion">
                    <h2 id="seccion-datos" class="text-compacto font-medium">
                        Datos de la orden
                    </h2>
                </div>
                <dl
                    class="grid gap-x-6 gap-y-3 px-4 py-3 text-compacto sm:grid-cols-2 lg:grid-cols-4"
                >
                    <div>
                        <dt class="text-muted-foreground">Cantidad</dt>
                        <dd class="tabular-nums">
                            Planeada
                            {{ formatearCantidad(orden.cantidad_planeada) }} ·
                            producida
                            {{ formatearCantidad(orden.cantidad_producida) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Resultado</dt>
                        <dd class="tabular-nums">
                            Aprobadas
                            {{ formatearCantidad(orden.cantidad_aprobada) }} ·
                            rechazadas
                            {{ formatearCantidad(orden.cantidad_rechazada) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Receta</dt>
                        <dd>
                            {{
                                orden.version_receta
                                    ? `Versión ${orden.version_receta} (congelada)`
                                    : 'Se congela al planificar'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Máquina</dt>
                        <dd>
                            <template v-if="orden.maquina">
                                {{ orden.maquina.nombre }}
                                <IndicadorEstado
                                    v-if="!orden.maquina.disponible"
                                    :etiqueta="orden.maquina.estado_etiqueta"
                                    tono="peligro"
                                />
                            </template>
                            <template v-else>—</template>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Almacén</dt>
                        <dd>{{ orden.almacen }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Prioridad</dt>
                        <dd>{{ orden.prioridad_etiqueta }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Compromiso</dt>
                        <dd>{{ orden.fecha_compromiso ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">División</dt>
                        <dd class="tabular-nums">
                            {{ orden.numero_division }}
                        </dd>
                    </div>
                    <div v-if="orden.motivo_pausa" class="sm:col-span-2">
                        <dt class="text-muted-foreground">Motivo de pausa</dt>
                        <dd>{{ orden.motivo_pausa }}</dd>
                    </div>
                    <div v-if="orden.motivo_rechazo" class="sm:col-span-2">
                        <dt class="text-muted-foreground">Motivo de rechazo</dt>
                        <dd>{{ orden.motivo_rechazo }}</dd>
                    </div>
                    <div v-if="orden.motivo_cancelacion" class="sm:col-span-2">
                        <dt class="text-muted-foreground">
                            Motivo de cancelación
                        </dt>
                        <dd>{{ orden.motivo_cancelacion }}</dd>
                    </div>
                    <div v-if="orden.notas" class="sm:col-span-4">
                        <dt class="text-muted-foreground">Notas</dt>
                        <dd class="whitespace-pre-line">{{ orden.notas }}</dd>
                    </div>
                </dl>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-consumos">
                <div :class="claseEncabezadoSeccion">
                    <h2 id="seccion-consumos" class="text-compacto font-medium">
                        Consumo de materiales
                    </h2>
                </div>
                <DataTable
                    :columnas="columnasConsumo"
                    :filas="consumos"
                    etiqueta="Consumo de materiales"
                >
                    <template #celda-articulo="{ fila }">
                        <span class="block">{{ fila.articulo }}</span>
                        <span class="block text-xs text-muted-foreground">{{
                            fila.tipo_etiqueta
                        }}</span>
                    </template>
                    <template #celda-estimada="{ fila }">
                        <span class="tabular-nums"
                            >{{ formatearCantidad(fila.cantidad_estimada) }}
                            {{ fila.unidad }}</span
                        >
                    </template>
                    <template #celda-real="{ fila }">
                        <span class="tabular-nums">{{
                            fila.cantidad_real !== null
                                ? `${formatearCantidad(fila.cantidad_real)} ${fila.unidad}`
                                : '—'
                        }}</span>
                    </template>
                    <template #celda-costo="{ fila }">
                        <span class="block tabular-nums">{{
                            formatearCentavos(fila.costo_total_centavos ?? 0)
                        }}</span>
                        <span
                            v-if="fila.costo_unitario"
                            class="block text-xs text-muted-foreground tabular-nums"
                            >{{ formatearCostoUnitario(fila.costo_unitario) }} /
                            {{ fila.unidad }}</span
                        >
                    </template>
                    <template #vacio>
                        <p
                            class="px-4 py-6 text-compacto text-muted-foreground"
                        >
                            Los consumos se calculan al planificar la orden.
                        </p>
                    </template>
                </DataTable>
            </section>

            <section
                v-if="operaciones.length > 0"
                :class="claseSeccion"
                aria-labelledby="seccion-operaciones"
            >
                <div :class="claseEncabezadoSeccion">
                    <h2
                        id="seccion-operaciones"
                        class="text-compacto font-medium"
                    >
                        Operaciones planeadas
                    </h2>
                </div>
                <ul class="divide-y text-compacto">
                    <li
                        v-for="operacion in operaciones"
                        :key="operacion.id"
                        class="flex flex-wrap justify-between gap-2 px-4 py-2"
                    >
                        <span>
                            {{ operacion.nombre }}
                            <span class="text-muted-foreground">{{
                                operacion.maquina ??
                                operacion.tipo_maquina ??
                                'Manual'
                            }}</span>
                        </span>
                        <span class="text-muted-foreground tabular-nums">
                            Máquina
                            {{ formatearHoras(operacion.horas_maquina) }} · mano
                            de obra
                            {{ formatearHoras(operacion.horas_mano_obra) }}
                        </span>
                    </li>
                </ul>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-tiempos">
                <div :class="claseEncabezadoSeccion">
                    <h2 id="seccion-tiempos" class="text-compacto font-medium">
                        Tiempos registrados
                    </h2>
                </div>
                <DataTable
                    :columnas="columnasTiempo"
                    :filas="tiempos"
                    etiqueta="Tiempos registrados"
                >
                    <template #celda-tipo="{ fila }">
                        <span :class="{ 'line-through': fila.anulado }">{{
                            fila.tipo_etiqueta
                        }}</span>
                        <span
                            v-if="fila.anulado"
                            class="block text-xs text-muted-foreground"
                            >Anulado: {{ fila.motivo_anulacion }}</span
                        >
                    </template>
                    <template #celda-detalle="{ fila }">
                        <span class="text-compacto">{{
                            [fila.operacion, fila.maquina, fila.empleado]
                                .filter(Boolean)
                                .join(' · ') || '—'
                        }}</span>
                    </template>
                    <template #celda-periodo="{ fila }">
                        <span class="text-compacto text-muted-foreground"
                            >{{ fila.inicio }} – {{ fila.fin }}</span
                        >
                    </template>
                    <template #celda-minutos="{ fila }">
                        <span class="tabular-nums">{{
                            formatearMinutos(fila.minutos)
                        }}</span>
                    </template>
                    <template #celda-acciones="{ fila }">
                        <button
                            v-if="
                                permisos.ejecutar &&
                                !fila.anulado &&
                                !orden.es_final
                            "
                            type="button"
                            class="text-compacto font-medium text-foreground hover:underline"
                            @click="abrirAnulacion(fila)"
                        >
                            Anular
                        </button>
                    </template>
                    <template #vacio>
                        <p
                            class="px-4 py-6 text-compacto text-muted-foreground"
                        >
                            Sin tiempos registrados.
                        </p>
                    </template>
                </DataTable>
            </section>

            <section
                v-if="costos"
                :class="claseSeccion"
                aria-labelledby="seccion-costos"
            >
                <div :class="claseEncabezadoSeccion">
                    <h2 id="seccion-costos" class="text-compacto font-medium">
                        Costos y varianzas
                    </h2>
                    <span class="text-xs text-muted-foreground"
                        >Al inventario solo entran materiales, insumos y
                        empaque; el resto es dato gerencial.</span
                    >
                </div>
                <div class="grid gap-4 px-4 py-3 lg:grid-cols-2">
                    <table class="w-full text-compacto">
                        <thead class="text-left text-muted-foreground">
                            <tr>
                                <th class="py-1 font-normal">Componente</th>
                                <th class="py-1 text-right font-normal">
                                    Estimado
                                </th>
                                <th class="py-1 text-right font-normal">
                                    Real
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="fila in filasCosto" :key="fila.clave">
                                <td
                                    class="py-1"
                                    :class="{
                                        'font-medium': fila.clave === 'total',
                                    }"
                                >
                                    {{ fila.etiqueta }}
                                </td>
                                <td class="py-1 text-right tabular-nums">
                                    {{ formatearCentavos(fila.estimado) }}
                                </td>
                                <td class="py-1 text-right tabular-nums">
                                    {{ formatearImporte(fila.real) }}
                                </td>
                            </tr>
                            <tr v-if="costos.merma_centavos > 0">
                                <td class="py-1">Merma registrada</td>
                                <td></td>
                                <td class="py-1 text-right tabular-nums">
                                    {{
                                        formatearCentavos(costos.merma_centavos)
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <table
                        v-if="Object.keys(costos.varianzas).length > 0"
                        class="w-full text-compacto"
                    >
                        <thead class="text-left text-muted-foreground">
                            <tr>
                                <th class="py-1 font-normal">
                                    Varianza (positiva = desfavorable)
                                </th>
                                <th class="py-1 text-right font-normal">
                                    Importe
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="(etiqueta, clave) in etiquetasVarianza"
                                :key="clave"
                            >
                                <td
                                    class="py-1"
                                    :class="{
                                        'font-medium': clave === 'total',
                                    }"
                                >
                                    {{ etiqueta }}
                                </td>
                                <td class="py-1 text-right tabular-nums">
                                    {{
                                        formatearImporte(
                                            costos.varianzas[clave],
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="text-compacto text-muted-foreground">
                        Las varianzas se calculan cuando la orden inicia.
                    </p>
                </div>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-historial">
                <div :class="claseEncabezadoSeccion">
                    <h2
                        id="seccion-historial"
                        class="text-compacto font-medium"
                    >
                        Historial
                    </h2>
                </div>
                <ol class="divide-y text-compacto">
                    <li
                        v-for="evento in eventos"
                        :key="evento.id"
                        class="flex flex-wrap justify-between gap-2 px-4 py-2"
                    >
                        <span>
                            {{
                                evento.estado_anterior
                                    ? `${evento.estado_anterior} → ${evento.estado_nuevo}`
                                    : evento.estado_nuevo
                            }}
                            <span
                                v-if="evento.motivo"
                                class="text-muted-foreground"
                                >· {{ evento.motivo }}</span
                            >
                        </span>
                        <span class="text-muted-foreground"
                            >{{ evento.usuario ?? 'Sistema' }} ·
                            {{ evento.ocurrio_en }}</span
                        >
                    </li>
                </ol>
            </section>
        </div>

        <Dialog v-model:open="abierto">
            <DialogContent class="sm:max-w-lg">
                <form
                    v-if="dialogo"
                    class="flex flex-col gap-4"
                    novalidate
                    @submit.prevent="enviar"
                >
                    <DialogHeader>
                        <DialogTitle>{{ titulosDialogo[dialogo] }}</DialogTitle>
                        <DialogDescription v-if="dialogo === 'cancelar'">
                            {{
                                enProceso
                                    ? 'Lo consumido regresa al almacén y lo que no indiques como recuperable se registra como merma.'
                                    : 'La orden aún no consume material.'
                            }}
                        </DialogDescription>
                        <DialogDescription v-else-if="dialogo === 'terminar'">
                            Las piezas no aprobadas se registran como merma; si
                            no apruebas ninguna, la orden queda rechazada.
                        </DialogDescription>
                        <DialogDescription v-else-if="dialogo === 'consumo'">
                            La diferencia contra lo ya consumido se ajusta en el
                            almacén al costo promedio vigente.
                        </DialogDescription>
                    </DialogHeader>

                    <CampoFormulario
                        v-if="
                            ['pausar', 'cancelar', 'anular'].includes(dialogo)
                        "
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Motivo"
                        :error="formulario.errors.motivo"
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

                    <CampoFormulario
                        v-if="dialogo === 'maquina'"
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Máquina disponible"
                        :error="formulario.errors.maquina_id"
                    >
                        <select
                            :id="id"
                            v-model="formulario.maquina_id"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseSelect"
                        >
                            <option value="" disabled>Selecciona</option>
                            <option
                                v-for="m in maquinas"
                                :key="m.id"
                                :value="String(m.id)"
                            >
                                {{ m.nombre }}
                            </option>
                        </select>
                    </CampoFormulario>

                    <CampoFormulario
                        v-if="dialogo === 'dividir' || dialogo === 'retrabajo'"
                        v-slot="{ id, invalido, describedBy }"
                        :etiqueta="
                            dialogo === 'dividir'
                                ? 'Cantidad para la nueva división'
                                : 'Cantidad a retrabajar'
                        "
                        :error="formulario.errors.cantidad"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.cantidad"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>

                    <CampoFormulario
                        v-if="dialogo === 'calidad'"
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Piezas producidas"
                        :error="formulario.errors.cantidad_producida"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.cantidad_producida"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>

                    <template v-if="dialogo === 'terminar'">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Piezas aprobadas"
                            :error="formulario.errors.cantidad_aprobada"
                        >
                            <Input
                                :id="id"
                                v-model="formulario.cantidad_aprobada"
                                inputmode="decimal"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Motivo del rechazo"
                            :error="formulario.errors.motivo_rechazo"
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="formulario.motivo_rechazo"
                                maxlength="500"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="claseInput"
                            />
                        </CampoFormulario>
                    </template>

                    <fieldset
                        v-if="
                            dialogo === 'consumo' ||
                            dialogo === 'calidad' ||
                            (dialogo === 'cancelar' && enProceso)
                        "
                        class="flex flex-col gap-2"
                    >
                        <legend
                            class="mb-1 text-compacto text-muted-foreground"
                        >
                            {{
                                dialogo === 'cancelar'
                                    ? 'Cantidad recuperable por componente'
                                    : 'Consumo real por componente'
                            }}
                        </legend>
                        <label
                            v-for="c in consumos"
                            :key="c.id"
                            class="grid grid-cols-[1fr_8rem] items-center gap-2 text-compacto"
                        >
                            <span
                                >{{ c.articulo }}
                                <span class="text-muted-foreground"
                                    >({{ c.unidad }})</span
                                ></span
                            >
                            <Input
                                v-if="dialogo === 'cancelar'"
                                v-model="formulario.recuperable[c.id]"
                                inputmode="decimal"
                                placeholder="0"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                            <Input
                                v-else
                                v-model="formulario.consumos[c.id]"
                                inputmode="decimal"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                        </label>
                        <p
                            v-if="formulario.errors.consumos"
                            class="text-xs text-danger"
                        >
                            {{ formulario.errors.consumos }}
                        </p>
                    </fieldset>

                    <template v-if="dialogo === 'tiempo'">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Tipo"
                            :error="formularioTiempo.errors.tipo"
                        >
                            <select
                                :id="id"
                                v-model="formularioTiempo.tipo"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="claseSelect"
                            >
                                <option value="maquina">Máquina</option>
                                <option value="mano_obra">Mano de obra</option>
                            </select>
                        </CampoFormulario>
                        <CampoFormulario
                            v-if="formularioTiempo.tipo === 'maquina'"
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Operación"
                            :error="formularioTiempo.errors.operacion_receta_id"
                        >
                            <select
                                :id="id"
                                v-model="formularioTiempo.operacion_receta_id"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="claseSelect"
                            >
                                <option
                                    v-for="op in operaciones"
                                    :key="op.id"
                                    :value="String(op.id)"
                                >
                                    {{ op.nombre }}
                                </option>
                            </select>
                        </CampoFormulario>
                        <CampoFormulario
                            v-else
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Empleado"
                            :error="formularioTiempo.errors.empleado_id"
                        >
                            <select
                                :id="id"
                                v-model="formularioTiempo.empleado_id"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="claseSelect"
                            >
                                <option value="" disabled>Selecciona</option>
                                <option
                                    v-for="e in empleados"
                                    :key="e.id"
                                    :value="String(e.id)"
                                >
                                    {{ e.nombre }}
                                </option>
                            </select>
                        </CampoFormulario>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <CampoFormulario
                                v-slot="{ id, invalido, describedBy }"
                                etiqueta="Inicio"
                                :error="formularioTiempo.errors.inicio"
                            >
                                <Input
                                    :id="id"
                                    v-model="formularioTiempo.inicio"
                                    type="datetime-local"
                                    :aria-invalid="invalido || undefined"
                                    :aria-describedby="describedBy"
                                    :class="claseInput"
                                />
                            </CampoFormulario>
                            <CampoFormulario
                                v-slot="{ id, invalido, describedBy }"
                                etiqueta="Fin"
                                :error="formularioTiempo.errors.fin"
                            >
                                <Input
                                    :id="id"
                                    v-model="formularioTiempo.fin"
                                    type="datetime-local"
                                    :aria-invalid="invalido || undefined"
                                    :aria-describedby="describedBy"
                                    :class="claseInput"
                                />
                            </CampoFormulario>
                        </div>
                    </template>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="dialogo = null"
                            >Cerrar</Button
                        >
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="
                                formulario.processing ||
                                formularioTiempo.processing
                            "
                        >
                            <Spinner
                                v-if="
                                    formulario.processing ||
                                    formularioTiempo.processing
                                "
                            />
                            Confirmar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
