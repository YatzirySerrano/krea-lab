<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Download, Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import {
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
    formatearPorcentaje,
    formatearTamano,
    tonoEstadoMantenimiento,
    tonoEstadoMaquina,
} from '@/components/maquinaria/presentacion';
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
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { descartar as descartarAlerta } from '@/routes/admin/maquinaria/alertas';
import {
    descargar,
    destroy as eliminarDocumento,
    store as guardarDocumento,
} from '@/routes/admin/maquinaria/documentos';
import { store as guardarIncidencia } from '@/routes/admin/maquinaria/incidencias';
import {
    cancelar as cancelarMantenimiento,
    completar as completarMantenimiento,
    iniciar as iniciarMantenimiento,
    store as programarMantenimiento,
} from '@/routes/admin/maquinaria/mantenimientos';
import {
    edit,
    estado as cambiarEstado,
    index,
    show,
} from '@/routes/admin/maquinaria/maquinas';
import {
    store as guardarPlan,
    update as actualizarPlan,
} from '@/routes/admin/maquinaria/planes';
import {
    store as guardarRefaccion,
    update as actualizarRefaccion,
} from '@/routes/admin/maquinaria/refacciones';
import {
    anular as anularUso,
    store as guardarUso,
} from '@/routes/admin/maquinaria/usos';
import type { OpcionSelector, Paginador } from '@/types';
import type {
    AlertaAbierta,
    DocumentoMaquina,
    MantenimientoFila,
    MaquinaDetalle,
    PlanMantenimiento,
    RefaccionMaquina,
    UsoMaquina,
} from '@/types/maquinaria';

const props = defineProps<{
    maquina: MaquinaDetalle;
    usos: Paginador<UsoMaquina>;
    mantenimientos: MantenimientoFila[] | null;
    planes: PlanMantenimiento[];
    alertas: AlertaAbierta[] | null;
    documentos: DocumentoMaquina[];
    refacciones: RefaccionMaquina[];
    opciones: {
        estados: OpcionSelector[];
        tiposDocumento: OpcionSelector[];
        tiposRefaccion: OpcionSelector[];
        tiposMantenimiento: OpcionSelector[];
        articulos: OpcionSelector[];
    };
    permisos: {
        administrar: boolean;
        registrar: boolean;
        verMantenimientos: boolean;
        gestionarDocumentos: boolean;
        verCostos: boolean;
        registrarCuentaPorPagar: boolean;
    };
    categoriasGasto: (OpcionSelector & { clave: string })[];
}>();

defineOptions({
    layout: (paginaProps: { maquina: { id: number; nombre: string } }) => ({
        breadcrumbs: [
            { title: 'Máquinas', href: index() },
            {
                title: paginaProps.maquina.nombre,
                href: show(paginaProps.maquina.id),
            },
        ],
    }),
});

type Dialogo =
    | 'estado'
    | 'uso'
    | 'mantenimiento'
    | 'incidencia'
    | 'completar'
    | 'plan'
    | 'refaccion'
    | 'documento'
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

const alGuardar = { preserveScroll: true, onSuccess: () => cerrar() };

function cerrar(): void {
    dialogo.value = null;
}

const estadosDestino = computed(() =>
    props.opciones.estados.filter(
        (estado) => estado.valor !== props.maquina.estado,
    ),
);

const formularioEstado = useForm({ estado: '', motivo: '' });
function abrirEstado(): void {
    formularioEstado.reset();
    formularioEstado.clearErrors();
    formularioEstado.estado = estadosDestino.value[0]?.valor ?? '';
    dialogo.value = 'estado';
}

const formularioUso = useForm({ inicio: '', fin: '', notas: '' });
function abrirUso(): void {
    formularioUso.clearErrors();
    formularioUso.inicio = ahoraLocal(-60);
    formularioUso.fin = ahoraLocal();
    formularioUso.notas = '';
    dialogo.value = 'uso';
}

const formularioMantenimiento = useForm({
    tipo: 'preventivo',
    titulo: '',
    descripcion: '',
    programado_para: '',
    plan_mantenimiento_id: '',
    proveedor_servicio: '',
    notas: '',
    alerta_id: '',
});
function abrirMantenimiento(alerta: AlertaAbierta | null = null): void {
    formularioMantenimiento.reset();
    formularioMantenimiento.clearErrors();

    if (alerta) {
        const plan = props.planes.find(
            (p) => p.id === alerta.plan_mantenimiento_id,
        );
        formularioMantenimiento.titulo = plan?.descripcion ?? '';
        formularioMantenimiento.plan_mantenimiento_id = String(
            alerta.plan_mantenimiento_id,
        );
        formularioMantenimiento.alerta_id = String(alerta.id);
    }

    dialogo.value = 'mantenimiento';
}

const formularioIncidencia = useForm({
    titulo: '',
    descripcion: '',
    deja_fuera_servicio: false,
});
function abrirIncidencia(): void {
    formularioIncidencia.reset();
    formularioIncidencia.clearErrors();
    dialogo.value = 'incidencia';
}

const mantenimientoActual = ref<MantenimientoFila | null>(null);
const formularioCompletar = useForm({
    costo_refacciones: '',
    costo_servicio: '',
    proveedor_servicio: '',
    refacciones_usadas: '',
    horometro_horas: '',
    notas: '',
    cuenta_por_pagar: false,
    categoria_financiera_id: '',
    impuesto: '',
    fecha_vencimiento: '',
});
function abrirCompletar(mantenimiento: MantenimientoFila): void {
    mantenimientoActual.value = mantenimiento;
    formularioCompletar.reset();
    formularioCompletar.clearErrors();
    formularioCompletar.proveedor_servicio =
        mantenimiento.proveedor_servicio ?? '';
    formularioCompletar.horometro_horas = props.maquina.horometro_horas;
    formularioCompletar.categoria_financiera_id =
        props.categoriasGasto.find((c) => c.clave === 'gastos_operativos')
            ?.valor ?? '';
    dialogo.value = 'completar';
}

const planActual = ref<PlanMantenimiento | null>(null);
const formularioPlan = useForm({
    descripcion: '',
    cada_horas: '',
    cada_dias: '',
    aviso_anticipado_porcentaje: '10',
    activo: true,
});
function abrirPlan(plan: PlanMantenimiento | null = null): void {
    planActual.value = plan;
    formularioPlan.clearErrors();
    formularioPlan.descripcion = plan?.descripcion ?? '';
    formularioPlan.cada_horas = plan?.cada_horas ?? '';
    formularioPlan.cada_dias = plan?.cada_dias ? String(plan.cada_dias) : '';
    formularioPlan.aviso_anticipado_porcentaje =
        plan?.aviso_anticipado_porcentaje ?? '10';
    formularioPlan.activo = plan?.activo ?? true;
    dialogo.value = 'plan';
}

const refaccionActual = ref<RefaccionMaquina | null>(null);
const formularioRefaccion = useForm({
    tipo: 'refaccion',
    nombre: '',
    numero_parte: '',
    articulo_inventario_id: '',
    notas: '',
    activo: true,
});
function abrirRefaccion(refaccion: RefaccionMaquina | null = null): void {
    refaccionActual.value = refaccion;
    formularioRefaccion.clearErrors();
    formularioRefaccion.tipo = refaccion?.tipo ?? 'refaccion';
    formularioRefaccion.nombre = refaccion?.nombre ?? '';
    formularioRefaccion.numero_parte = refaccion?.numero_parte ?? '';
    formularioRefaccion.articulo_inventario_id =
        refaccion?.articulo_inventario_id
            ? String(refaccion.articulo_inventario_id)
            : '';
    formularioRefaccion.notas = refaccion?.notas ?? '';
    formularioRefaccion.activo = refaccion?.activo ?? true;
    dialogo.value = 'refaccion';
}

const formularioDocumento = useForm<{
    tipo: string;
    nombre: string;
    archivo: File | null;
}>({ tipo: 'manual', nombre: '', archivo: null });
function abrirDocumento(): void {
    formularioDocumento.reset();
    formularioDocumento.clearErrors();
    dialogo.value = 'documento';
}
function elegirArchivo(evento: Event): void {
    const entrada = evento.target as HTMLInputElement;
    formularioDocumento.archivo = entrada.files?.[0] ?? null;
}

/** Confirmaciones con motivo (anular uso, cancelar mantenimiento, descartar alerta). */
type Confirmacion = {
    titulo: string;
    descripcion: string;
    url: string;
    conMotivo: boolean;
    tono: 'neutro' | 'peligro';
    textoConfirmar: string;
};
const confirmacion = ref<Confirmacion | null>(null);
const motivo = ref('');
const errorMotivo = ref<string | undefined>();
const procesando = ref(false);
const confirmacionAbierta = computed({
    get: () => confirmacion.value !== null,
    set: (valor: boolean) => {
        if (!valor) {
            confirmacion.value = null;
        }
    },
});

function pedirConfirmacion(datos: Confirmacion): void {
    motivo.value = '';
    errorMotivo.value = undefined;
    confirmacion.value = datos;
}

function confirmar(): void {
    if (!confirmacion.value) {
        return;
    }

    const destino = confirmacion.value;
    router.visit(destino.url, {
        // Las acciones con motivo son POST; la única sin motivo es eliminar un documento.
        method: destino.conMotivo ? 'post' : 'delete',
        data: destino.conMotivo ? { motivo: motivo.value } : {},
        preserveScroll: true,
        onStart: () => (procesando.value = true),
        onFinish: () => (procesando.value = false),
        onSuccess: () => (confirmacion.value = null),
        onError: (errores) => {
            errorMotivo.value =
                errores.motivo ?? errores.estado ?? Object.values(errores)[0];
        },
    });
}

function iniciar(mantenimiento: MantenimientoFila): void {
    router.post(
        iniciarMantenimiento.url(mantenimiento.id),
        {},
        { preserveScroll: true },
    );
}

const garantia = computed(() => {
    if (props.maquina.garantia_hasta === null) {
        return '—';
    }

    return `${props.maquina.garantia_hasta}${props.maquina.garantia_vigente ? ' (vigente)' : ' (vencida)'}`;
});
</script>

<template>
    <Head :title="maquina.nombre" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="maquina.nombre"
            :descripcion="`${maquina.codigo} · ${maquina.tipo}`"
        >
            <template #acciones>
                <Button
                    v-if="permisos.registrar && maquina.estado !== 'baja'"
                    size="sm"
                    variant="outline"
                    @click="abrirUso"
                >
                    Registrar uso
                </Button>
                <Button
                    v-if="permisos.registrar && maquina.estado !== 'baja'"
                    size="sm"
                    variant="outline"
                    @click="abrirIncidencia"
                >
                    Reportar incidencia
                </Button>
                <Button
                    v-if="permisos.administrar && maquina.estado !== 'baja'"
                    size="sm"
                    variant="outline"
                    @click="abrirEstado"
                >
                    Cambiar estado
                </Button>
                <Button v-if="permisos.administrar" as-child size="sm">
                    <Link :href="edit(maquina.id)">
                        <Pencil />
                        Editar
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso
                v-if="alertas && alertas.length > 0"
                tono="advertencia"
                titulo="Mantenimiento preventivo pendiente"
            >
                <ul class="flex flex-col gap-1.5">
                    <li
                        v-for="alerta in alertas"
                        :key="alerta.id"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <span>{{ alerta.mensaje }}</span>
                        <template v-if="permisos.registrar">
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7"
                                @click="abrirMantenimiento(alerta)"
                                >Programar</Button
                            >
                            <Button
                                size="sm"
                                variant="ghost"
                                class="h-7"
                                @click="
                                    pedirConfirmacion({
                                        titulo: 'Descartar alerta',
                                        descripcion:
                                            'La alerta se cierra sin registrar mantenimiento. Indica el motivo; queda en la bitácora.',
                                        url: descartarAlerta.url(alerta.id),
                                        conMotivo: true,
                                        tono: 'neutro',
                                        textoConfirmar: 'Descartar',
                                    })
                                "
                                >Descartar</Button
                            >
                        </template>
                    </li>
                </ul>
            </Aviso>

            <section :class="claseSeccion" aria-labelledby="seccion-ficha">
                <div :class="claseEncabezadoSeccion">
                    <h2 id="seccion-ficha" class="text-compacto font-medium">
                        Ficha
                    </h2>
                    <IndicadorEstado
                        :etiqueta="maquina.estado_etiqueta"
                        :tono="tonoEstadoMaquina(maquina.estado)"
                    />
                </div>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-2 lg:grid-cols-4"
                >
                    <div>
                        <dt class="text-muted-foreground">
                            Disponible para producción
                        </dt>
                        <dd>{{ maquina.disponible ? 'Sí' : 'No' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Horómetro</dt>
                        <dd class="tabular-nums">
                            {{ formatearHoras(maquina.horometro_horas) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Marca y modelo</dt>
                        <dd>
                            {{
                                [maquina.marca, maquina.modelo]
                                    .filter(Boolean)
                                    .join(' ') || '—'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Número de serie</dt>
                        <dd class="font-mono">
                            {{ maquina.numero_serie ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Responsable</dt>
                        <dd>{{ maquina.responsable ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            Operador responsable
                        </dt>
                        <dd>{{ maquina.empleado_responsable ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Ubicación</dt>
                        <dd>
                            {{
                                [maquina.almacen, maquina.ubicacion]
                                    .filter(Boolean)
                                    .join(' · ') || '—'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Adquisición</dt>
                        <dd>{{ maquina.fecha_adquisicion ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Garantía</dt>
                        <dd>{{ garantia }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Vida útil</dt>
                        <dd class="tabular-nums">
                            {{ formatearHoras(maquina.vida_util_horas) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Consumo nominal</dt>
                        <dd class="tabular-nums">
                            {{
                                maquina.potencia_watts
                                    ? `${maquina.potencia_watts} W × ${maquina.factor_uso_potencia}`
                                    : '—'
                            }}
                        </dd>
                    </div>
                    <template v-if="permisos.verCostos">
                        <div>
                            <dt class="text-muted-foreground">
                                Costo de adquisición
                            </dt>
                            <dd class="tabular-nums">
                                {{
                                    maquina.costo_adquisicion_centavos !== null
                                        ? formatearCentavos(
                                              maquina.costo_adquisicion_centavos,
                                          )
                                        : '—'
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">
                                Depreciación gerencial por hora
                            </dt>
                            <dd class="tabular-nums">
                                {{
                                    maquina.depreciacion_por_hora !== null
                                        ? formatearCostoUnitario(
                                              maquina.depreciacion_por_hora,
                                          )
                                        : 'Faltan costo o vida útil'
                                }}
                            </dd>
                        </div>
                    </template>
                    <div
                        v-if="maquina.notas"
                        class="sm:col-span-2 lg:col-span-4"
                    >
                        <dt class="text-muted-foreground">Notas</dt>
                        <dd class="whitespace-pre-line">{{ maquina.notas }}</dd>
                    </div>
                </dl>
            </section>

            <section
                v-if="mantenimientos !== null"
                :class="claseSeccion"
                aria-labelledby="seccion-mantenimientos"
            >
                <div :class="claseEncabezadoSeccion">
                    <h2
                        id="seccion-mantenimientos"
                        class="text-compacto font-medium"
                    >
                        Mantenimientos e incidencias
                    </h2>
                    <Button
                        v-if="permisos.registrar && maquina.estado !== 'baja'"
                        size="sm"
                        variant="outline"
                        @click="abrirMantenimiento()"
                    >
                        <Plus />
                        Programar
                    </Button>
                </div>
                <p
                    v-if="mantenimientos.length === 0"
                    class="p-4 text-compacto text-muted-foreground"
                >
                    Sin mantenimientos registrados.
                </p>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-compacto">
                        <thead class="text-left text-xs text-muted-foreground">
                            <tr class="border-b">
                                <th class="px-4 py-2 font-medium">
                                    Mantenimiento
                                </th>
                                <th class="px-4 py-2 font-medium">
                                    Programado
                                </th>
                                <th class="px-4 py-2 font-medium">Realizado</th>
                                <th
                                    v-if="
                                        mantenimientos.some(
                                            (m) =>
                                                m.costo_servicio_centavos !==
                                                null,
                                        )
                                    "
                                    class="px-4 py-2 text-right font-medium"
                                >
                                    Costo
                                </th>
                                <th class="px-4 py-2 font-medium">Estado</th>
                                <th class="px-4 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="m in mantenimientos"
                                :key="m.id"
                                class="border-b align-top last:border-0"
                            >
                                <td class="px-4 py-2">
                                    <span class="font-medium">{{
                                        m.titulo
                                    }}</span>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                    >
                                        {{
                                            m.es_incidencia
                                                ? 'Incidencia'
                                                : m.tipo_etiqueta
                                        }}
                                        <template v-if="m.motivo_cancelacion">
                                            ·
                                            {{ m.motivo_cancelacion }}</template
                                        >
                                    </span>
                                </td>
                                <td class="px-4 py-2">
                                    {{ m.programado_para ?? '—' }}
                                </td>
                                <td class="px-4 py-2">
                                    {{ m.fin ?? m.inicio ?? '—' }}
                                </td>
                                <td
                                    v-if="
                                        mantenimientos.some(
                                            (x) =>
                                                x.costo_servicio_centavos !==
                                                null,
                                        )
                                    "
                                    class="px-4 py-2 text-right tabular-nums"
                                >
                                    {{
                                        m.estado === 'completado'
                                            ? formatearCentavos(
                                                  (m.costo_servicio_centavos ??
                                                      0) +
                                                      (m.costo_refacciones_centavos ??
                                                          0),
                                              )
                                            : '—'
                                    }}
                                </td>
                                <td class="px-4 py-2">
                                    <IndicadorEstado
                                        :etiqueta="m.estado_etiqueta"
                                        :tono="
                                            tonoEstadoMantenimiento(m.estado)
                                        "
                                    />
                                </td>
                                <td class="px-4 py-2">
                                    <div
                                        v-if="permisos.registrar"
                                        class="flex justify-end gap-1"
                                    >
                                        <Button
                                            v-if="m.estado === 'programado'"
                                            size="sm"
                                            variant="outline"
                                            class="h-7"
                                            @click="iniciar(m)"
                                            >Iniciar</Button
                                        >
                                        <Button
                                            v-if="
                                                m.estado === 'programado' ||
                                                m.estado === 'en_proceso'
                                            "
                                            size="sm"
                                            variant="outline"
                                            class="h-7"
                                            @click="abrirCompletar(m)"
                                            >Completar</Button
                                        >
                                        <Button
                                            v-if="
                                                m.estado === 'programado' ||
                                                m.estado === 'en_proceso'
                                            "
                                            size="sm"
                                            variant="ghost"
                                            class="h-7"
                                            @click="
                                                pedirConfirmacion({
                                                    titulo: 'Cancelar mantenimiento',
                                                    descripcion:
                                                        'Si la máquina estaba detenida por este mantenimiento, vuelve a su estado anterior.',
                                                    url: cancelarMantenimiento.url(
                                                        m.id,
                                                    ),
                                                    conMotivo: true,
                                                    tono: 'peligro',
                                                    textoConfirmar:
                                                        'Cancelar mantenimiento',
                                                })
                                            "
                                            >Cancelar</Button
                                        >
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-planes">
                <div :class="claseEncabezadoSeccion">
                    <h2 id="seccion-planes" class="text-compacto font-medium">
                        Planes de mantenimiento preventivo
                    </h2>
                    <Button
                        v-if="permisos.administrar"
                        size="sm"
                        variant="outline"
                        @click="abrirPlan()"
                    >
                        <Plus />
                        Nuevo plan
                    </Button>
                </div>
                <p
                    v-if="planes.length === 0"
                    class="p-4 text-compacto text-muted-foreground"
                >
                    Sin planes. Un plan genera alertas por horas de uso, por
                    días o por lo que ocurra primero.
                </p>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-compacto">
                        <thead class="text-left text-xs text-muted-foreground">
                            <tr class="border-b">
                                <th class="px-4 py-2 font-medium">Plan</th>
                                <th class="px-4 py-2 font-medium">
                                    Frecuencia
                                </th>
                                <th class="px-4 py-2 font-medium">
                                    Desde el último
                                </th>
                                <th class="px-4 py-2 font-medium">Próximo</th>
                                <th class="px-4 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="plan in planes"
                                :key="plan.id"
                                class="border-b last:border-0"
                                :class="{
                                    'text-muted-foreground': !plan.activo,
                                }"
                            >
                                <td class="px-4 py-2">
                                    {{ plan.descripcion }}
                                    <span v-if="!plan.activo" class="text-xs"
                                        >(inactivo)</span
                                    >
                                </td>
                                <td class="px-4 py-2">
                                    {{
                                        [
                                            plan.cada_horas
                                                ? `cada ${formatearHoras(plan.cada_horas)}`
                                                : null,
                                            plan.cada_dias
                                                ? `cada ${plan.cada_dias} días`
                                                : null,
                                        ]
                                            .filter(Boolean)
                                            .join(' o ')
                                    }}
                                    <span
                                        class="block text-xs text-muted-foreground"
                                    >
                                        Aviso anticipado
                                        {{
                                            formatearPorcentaje(
                                                plan.aviso_anticipado_porcentaje,
                                            )
                                        }}
                                    </span>
                                </td>
                                <td class="px-4 py-2 tabular-nums">
                                    {{
                                        formatearHoras(plan.horas_desde_ultimo)
                                    }}
                                    · {{ plan.fecha_base }}
                                </td>
                                <td class="px-4 py-2 tabular-nums">
                                    {{
                                        [
                                            plan.proximas_horas
                                                ? `a las ${formatearHoras(plan.proximas_horas)}`
                                                : null,
                                            plan.proxima_fecha,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    <Button
                                        v-if="permisos.administrar"
                                        size="icon"
                                        variant="ghost"
                                        class="size-7"
                                        :aria-label="`Editar plan ${plan.descripcion}`"
                                        @click="abrirPlan(plan)"
                                    >
                                        <Pencil />
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-usos">
                <div :class="claseEncabezadoSeccion">
                    <h2 id="seccion-usos" class="text-compacto font-medium">
                        Registro de uso
                    </h2>
                </div>
                <p
                    v-if="usos.data.length === 0"
                    class="p-4 text-compacto text-muted-foreground"
                >
                    Sin uso registrado.
                </p>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-compacto">
                        <thead class="text-left text-xs text-muted-foreground">
                            <tr class="border-b">
                                <th class="px-4 py-2 font-medium">Inicio</th>
                                <th class="px-4 py-2 font-medium">Fin</th>
                                <th class="px-4 py-2 text-right font-medium">
                                    Duración
                                </th>
                                <th class="px-4 py-2 font-medium">Origen</th>
                                <th class="px-4 py-2 font-medium">Registró</th>
                                <th class="px-4 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="uso in usos.data"
                                :key="uso.id"
                                class="border-b last:border-0"
                                :class="{
                                    'text-muted-foreground line-through':
                                        uso.anulado,
                                }"
                            >
                                <td class="px-4 py-2 tabular-nums">
                                    {{ uso.inicio }}
                                </td>
                                <td class="px-4 py-2 tabular-nums">
                                    {{ uso.fin }}
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums">
                                    {{ formatearMinutos(uso.minutos) }}
                                </td>
                                <td class="px-4 py-2">
                                    {{ uso.fuente }}
                                    <span
                                        v-if="uso.anulado"
                                        class="block text-xs no-underline"
                                        >Anulado:
                                        {{ uso.motivo_anulacion }}</span
                                    >
                                </td>
                                <td class="px-4 py-2">
                                    {{ uso.registrado_por ?? '—' }}
                                </td>
                                <td class="px-4 py-2 text-right">
                                    <Button
                                        v-if="
                                            permisos.registrar && !uso.anulado
                                        "
                                        size="sm"
                                        variant="ghost"
                                        class="h-7"
                                        @click="
                                            pedirConfirmacion({
                                                titulo: 'Anular registro de uso',
                                                descripcion:
                                                    'El registro se conserva como anulado y el horómetro se recalcula.',
                                                url: anularUso.url([
                                                    maquina.id,
                                                    uso.id,
                                                ]),
                                                conMotivo: true,
                                                tono: 'peligro',
                                                textoConfirmar: 'Anular',
                                            })
                                        "
                                        >Anular</Button
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Paginacion :paginador="usos" />
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section
                    :class="claseSeccion"
                    aria-labelledby="seccion-refacciones"
                >
                    <div :class="claseEncabezadoSeccion">
                        <h2
                            id="seccion-refacciones"
                            class="text-compacto font-medium"
                        >
                            Refacciones y accesorios
                        </h2>
                        <Button
                            v-if="permisos.administrar"
                            size="sm"
                            variant="outline"
                            @click="abrirRefaccion()"
                        >
                            <Plus />
                            Agregar
                        </Button>
                    </div>
                    <p
                        v-if="refacciones.length === 0"
                        class="p-4 text-compacto text-muted-foreground"
                    >
                        Sin refacciones registradas.
                    </p>
                    <ul v-else class="divide-y text-compacto">
                        <li
                            v-for="refaccion in refacciones"
                            :key="refaccion.id"
                            class="flex items-start justify-between gap-2 px-4 py-2"
                            :class="{
                                'text-muted-foreground': !refaccion.activo,
                            }"
                        >
                            <div class="min-w-0">
                                <span class="font-medium">{{
                                    refaccion.nombre
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ refaccion.tipo_etiqueta }}
                                    <template v-if="refaccion.numero_parte">
                                        · {{ refaccion.numero_parte }}</template
                                    >
                                    <template v-if="refaccion.articulo">
                                        · Inventario:
                                        {{ refaccion.articulo }}</template
                                    >
                                </span>
                            </div>
                            <Button
                                v-if="permisos.administrar"
                                size="icon"
                                variant="ghost"
                                class="size-7"
                                :aria-label="`Editar ${refaccion.nombre}`"
                                @click="abrirRefaccion(refaccion)"
                            >
                                <Pencil />
                            </Button>
                        </li>
                    </ul>
                </section>

                <section
                    :class="claseSeccion"
                    aria-labelledby="seccion-documentos"
                >
                    <div :class="claseEncabezadoSeccion">
                        <h2
                            id="seccion-documentos"
                            class="text-compacto font-medium"
                        >
                            Documentos
                        </h2>
                        <Button
                            v-if="permisos.gestionarDocumentos"
                            size="sm"
                            variant="outline"
                            @click="abrirDocumento"
                        >
                            <Plus />
                            Subir
                        </Button>
                    </div>
                    <p
                        v-if="documentos.length === 0"
                        class="p-4 text-compacto text-muted-foreground"
                    >
                        Sin documentos. Manuales, facturas y garantías se
                        guardan en almacenamiento privado.
                    </p>
                    <ul v-else class="divide-y text-compacto">
                        <li
                            v-for="documento in documentos"
                            :key="documento.id"
                            class="flex items-start justify-between gap-2 px-4 py-2"
                        >
                            <div class="min-w-0">
                                <span class="font-medium">{{
                                    documento.nombre
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ documento.tipo_etiqueta }} ·
                                    {{
                                        formatearTamano(documento.tamano_bytes)
                                    }}
                                    ·
                                    {{ documento.fecha }}
                                </span>
                            </div>
                            <div class="flex gap-1">
                                <Button
                                    v-if="documento.puede_descargar"
                                    as="a"
                                    :href="descargar.url(documento.id)"
                                    size="icon"
                                    variant="ghost"
                                    class="size-7"
                                    :aria-label="`Descargar ${documento.nombre}`"
                                >
                                    <Download />
                                </Button>
                                <span
                                    v-else
                                    class="text-xs text-muted-foreground"
                                    >Restringido</span
                                >
                                <Button
                                    v-if="permisos.gestionarDocumentos"
                                    size="icon"
                                    variant="ghost"
                                    class="size-7"
                                    :aria-label="`Eliminar ${documento.nombre}`"
                                    @click="
                                        pedirConfirmacion({
                                            titulo: 'Eliminar documento',
                                            descripcion: `Se elimina «${documento.nombre}» y su archivo. La acción queda en la bitácora.`,
                                            url: eliminarDocumento.url(
                                                documento.id,
                                            ),
                                            conMotivo: false,
                                            tono: 'peligro',
                                            textoConfirmar: 'Eliminar',
                                        })
                                    "
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        <Dialog v-model:open="abierto">
            <DialogContent class="sm:max-w-lg">
                <form
                    v-if="dialogo === 'estado'"
                    class="flex flex-col gap-4"
                    novalidate
                    @submit.prevent="
                        formularioEstado.submit(
                            cambiarEstado(maquina.id),
                            alGuardar,
                        )
                    "
                >
                    <DialogHeader>
                        <DialogTitle>Cambiar estado</DialogTitle>
                        <DialogDescription>
                            Una máquina que no está operativa no se puede
                            asignar a producción. La baja es definitiva.
                        </DialogDescription>
                    </DialogHeader>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nuevo estado"
                        :error="formularioEstado.errors.estado"
                        requerido
                    >
                        <select
                            :id="id"
                            v-model="formularioEstado.estado"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseSelect"
                        >
                            <option
                                v-for="e in estadosDestino"
                                :key="e.valor"
                                :value="e.valor"
                            >
                                {{ e.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Motivo"
                        :error="formularioEstado.errors.motivo"
                        requerido
                    >
                        <Textarea
                            :id="id"
                            v-model="formularioEstado.motivo"
                            rows="2"
                            maxlength="500"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="cerrar"
                            >Cancelar</Button
                        >
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="formularioEstado.processing"
                            ><Spinner
                                v-if="formularioEstado.processing"
                            />Cambiar estado</Button
                        >
                    </DialogFooter>
                </form>

                <form
                    v-else-if="dialogo === 'uso'"
                    class="flex flex-col gap-4"
                    novalidate
                    @submit.prevent="
                        formularioUso.submit(guardarUso(maquina.id), alGuardar)
                    "
                >
                    <DialogHeader>
                        <DialogTitle>Registrar uso</DialogTitle>
                        <DialogDescription>
                            Horario en hora del centro de México. El horómetro y
                            las alertas se actualizan al guardar.
                        </DialogDescription>
                    </DialogHeader>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Inicio"
                            :error="formularioUso.errors.inicio"
                            requerido
                        >
                            <Input
                                :id="id"
                                v-model="formularioUso.inicio"
                                type="datetime-local"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="claseInput"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Fin"
                            :error="formularioUso.errors.fin"
                            requerido
                        >
                            <Input
                                :id="id"
                                v-model="formularioUso.fin"
                                type="datetime-local"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="claseInput"
                            />
                        </CampoFormulario>
                    </div>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Notas"
                        :error="formularioUso.errors.notas"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioUso.notas"
                            maxlength="500"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="cerrar"
                            >Cancelar</Button
                        >
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="formularioUso.processing"
                            ><Spinner
                                v-if="formularioUso.processing"
                            />Registrar</Button
                        >
                    </DialogFooter>
                </form>

                <form
                    v-else-if="dialogo === 'mantenimiento'"
                    class="flex flex-col gap-4"
                    novalidate
                    @submit.prevent="
                        formularioMantenimiento.submit(
                            programarMantenimiento(maquina.id),
                            alGuardar,
                        )
                    "
                >
                    <DialogHeader>
                        <DialogTitle>Programar mantenimiento</DialogTitle>
                        <DialogDescription>
                            Al completarlo se reinicia el conteo del plan y se
                            atienden sus alertas abiertas.
                        </DialogDescription>
                    </DialogHeader>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Tipo"
                            :error="formularioMantenimiento.errors.tipo"
                            requerido
                        >
                            <select
                                :id="id"
                                v-model="formularioMantenimiento.tipo"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="claseSelect"
                            >
                                <option
                                    v-for="t in opciones.tiposMantenimiento"
                                    :key="t.valor"
                                    :value="t.valor"
                                >
                                    {{ t.etiqueta }}
                                </option>
                            </select>
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Fecha programada"
                            :error="
                                formularioMantenimiento.errors.programado_para
                            "
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="
                                    formularioMantenimiento.programado_para
                                "
                                type="date"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="claseInput"
                            />
                        </CampoFormulario>
                    </div>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Título"
                        :error="formularioMantenimiento.errors.titulo"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formularioMantenimiento.titulo"
                            maxlength="160"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Plan"
                        :error="
                            formularioMantenimiento.errors.plan_mantenimiento_id
                        "
                        opcional
                    >
                        <select
                            :id="id"
                            v-model="
                                formularioMantenimiento.plan_mantenimiento_id
                            "
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseSelect"
                        >
                            <option value="">Sin plan</option>
                            <option
                                v-for="p in planes.filter((x) => x.activo)"
                                :key="p.id"
                                :value="String(p.id)"
                            >
                                {{ p.descripcion }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Proveedor del servicio"
                        :error="
                            formularioMantenimiento.errors.proveedor_servicio
                        "
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioMantenimiento.proveedor_servicio"
                            maxlength="160"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Descripción"
                        :error="formularioMantenimiento.errors.descripcion"
                        opcional
                    >
                        <Textarea
                            :id="id"
                            v-model="formularioMantenimiento.descripcion"
                            rows="2"
                            maxlength="2000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="cerrar"
                            >Cancelar</Button
                        >
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="formularioMantenimiento.processing"
                            ><Spinner
                                v-if="formularioMantenimiento.processing"
                            />Programar</Button
                        >
                    </DialogFooter>
                </form>

                <form
                    v-else-if="dialogo === 'incidencia'"
                    class="flex flex-col gap-4"
                    novalidate
                    @submit.prevent="
                        formularioIncidencia.submit(
                            guardarIncidencia(maquina.id),
                            alGuardar,
                        )
                    "
                >
                    <DialogHeader>
                        <DialogTitle>Reportar incidencia</DialogTitle>
                        <DialogDescription>
                            Se registra como mantenimiento correctivo. Si la
                            máquina queda fuera de servicio, vuelve a operar al
                            completar o cancelar la incidencia.
                        </DialogDescription>
                    </DialogHeader>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Qué ocurrió"
                        :error="formularioIncidencia.errors.titulo"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formularioIncidencia.titulo"
                            maxlength="160"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Detalle"
                        :error="formularioIncidencia.errors.descripcion"
                        opcional
                    >
                        <Textarea
                            :id="id"
                            v-model="formularioIncidencia.descripcion"
                            rows="3"
                            maxlength="2000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <label class="flex items-center gap-2 text-compacto">
                        <Switch
                            v-model="formularioIncidencia.deja_fuera_servicio"
                        />
                        La máquina queda fuera de servicio
                    </label>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="cerrar"
                            >Cancelar</Button
                        >
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="formularioIncidencia.processing"
                            ><Spinner
                                v-if="formularioIncidencia.processing"
                            />Reportar</Button
                        >
                    </DialogFooter>
                </form>

                <form
                    v-else-if="dialogo === 'completar' && mantenimientoActual"
                    class="flex flex-col gap-4"
                    novalidate
                    @submit.prevent="
                        formularioCompletar.submit(
                            completarMantenimiento(mantenimientoActual.id),
                            alGuardar,
                        )
                    "
                >
                    <DialogHeader>
                        <DialogTitle
                            >Completar «{{
                                mantenimientoActual.titulo
                            }}»</DialogTitle
                        >
                        <DialogDescription>
                            Las refacciones son informativas. El costo del
                            servicio puede generar su cuenta por pagar en
                            finanzas; el pago se registra allá.
                        </DialogDescription>
                    </DialogHeader>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Costo de refacciones (MXN)"
                            :error="
                                formularioCompletar.errors.costo_refacciones
                            "
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="formularioCompletar.costo_refacciones"
                                inputmode="decimal"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Costo del servicio (MXN)"
                            :error="formularioCompletar.errors.costo_servicio"
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="formularioCompletar.costo_servicio"
                                inputmode="decimal"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Proveedor"
                            :error="
                                formularioCompletar.errors.proveedor_servicio
                            "
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="formularioCompletar.proveedor_servicio"
                                maxlength="160"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="claseInput"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Horómetro al terminar"
                            :error="formularioCompletar.errors.horometro_horas"
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="formularioCompletar.horometro_horas"
                                inputmode="decimal"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                        </CampoFormulario>
                    </div>
                    <fieldset
                        v-if="permisos.registrarCuentaPorPagar"
                        class="flex flex-col gap-3 border-t border-border pt-3"
                    >
                        <label
                            class="flex items-center gap-2 text-compacto text-foreground"
                        >
                            <input
                                v-model="formularioCompletar.cuenta_por_pagar"
                                type="checkbox"
                                class="size-4 accent-primary"
                            />
                            Registrar la cuenta por pagar del servicio
                        </label>
                        <div
                            v-if="formularioCompletar.cuenta_por_pagar"
                            class="grid gap-4 sm:grid-cols-3"
                        >
                            <CampoFormulario
                                v-slot="{ id, invalido, describedBy }"
                                etiqueta="Categoría de gasto"
                                :error="
                                    formularioCompletar.errors
                                        .categoria_financiera_id
                                "
                            >
                                <select
                                    :id="id"
                                    v-model="
                                        formularioCompletar.categoria_financiera_id
                                    "
                                    :aria-invalid="invalido || undefined"
                                    :aria-describedby="describedBy"
                                    :class="claseSelect"
                                >
                                    <option
                                        v-for="categoria in categoriasGasto"
                                        :key="categoria.valor"
                                        :value="categoria.valor"
                                    >
                                        {{ categoria.etiqueta }}
                                    </option>
                                </select>
                            </CampoFormulario>
                            <CampoFormulario
                                v-slot="{ id, invalido, describedBy }"
                                etiqueta="Impuesto (MXN)"
                                :error="formularioCompletar.errors.impuesto"
                                opcional
                            >
                                <Input
                                    :id="id"
                                    v-model="formularioCompletar.impuesto"
                                    inputmode="decimal"
                                    :aria-invalid="invalido || undefined"
                                    :aria-describedby="describedBy"
                                    :class="[
                                        claseInput,
                                        'text-right tabular-nums',
                                    ]"
                                />
                            </CampoFormulario>
                            <CampoFormulario
                                v-slot="{ id, invalido, describedBy }"
                                etiqueta="Vencimiento"
                                :error="
                                    formularioCompletar.errors.fecha_vencimiento
                                "
                                opcional
                            >
                                <Input
                                    :id="id"
                                    v-model="
                                        formularioCompletar.fecha_vencimiento
                                    "
                                    type="date"
                                    :aria-invalid="invalido || undefined"
                                    :aria-describedby="describedBy"
                                    :class="claseInput"
                                />
                            </CampoFormulario>
                        </div>
                    </fieldset>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Refacciones usadas"
                        :error="formularioCompletar.errors.refacciones_usadas"
                        opcional
                    >
                        <Textarea
                            :id="id"
                            v-model="formularioCompletar.refacciones_usadas"
                            rows="2"
                            maxlength="2000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Notas"
                        :error="formularioCompletar.errors.notas"
                        opcional
                    >
                        <Textarea
                            :id="id"
                            v-model="formularioCompletar.notas"
                            rows="2"
                            maxlength="2000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="cerrar"
                            >Cancelar</Button
                        >
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="formularioCompletar.processing"
                            ><Spinner
                                v-if="formularioCompletar.processing"
                            />Completar</Button
                        >
                    </DialogFooter>
                </form>

                <form
                    v-else-if="dialogo === 'plan'"
                    class="flex flex-col gap-4"
                    novalidate
                    @submit.prevent="
                        formularioPlan.submit(
                            planActual
                                ? actualizarPlan([maquina.id, planActual.id])
                                : guardarPlan(maquina.id),
                            alGuardar,
                        )
                    "
                >
                    <DialogHeader>
                        <DialogTitle>{{
                            planActual
                                ? 'Editar plan'
                                : 'Nuevo plan de mantenimiento'
                        }}</DialogTitle>
                        <DialogDescription>
                            Indica horas de uso, días o ambos; la alerta se
                            genera con lo que ocurra primero. El aviso
                            anticipado la adelanta un porcentaje del intervalo.
                        </DialogDescription>
                    </DialogHeader>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Descripción"
                        :error="formularioPlan.errors.descripcion"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formularioPlan.descripcion"
                            maxlength="255"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Cada (horas)"
                            :error="formularioPlan.errors.cada_horas"
                        >
                            <Input
                                :id="id"
                                v-model="formularioPlan.cada_horas"
                                inputmode="decimal"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Cada (días)"
                            :error="formularioPlan.errors.cada_dias"
                        >
                            <Input
                                :id="id"
                                v-model="formularioPlan.cada_dias"
                                inputmode="numeric"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Aviso anticipado (%)"
                            :error="
                                formularioPlan.errors
                                    .aviso_anticipado_porcentaje
                            "
                        >
                            <Input
                                :id="id"
                                v-model="
                                    formularioPlan.aviso_anticipado_porcentaje
                                "
                                inputmode="decimal"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="[claseInput, 'text-right tabular-nums']"
                            />
                        </CampoFormulario>
                    </div>
                    <label
                        v-if="planActual"
                        class="flex items-center gap-2 text-compacto"
                    >
                        <Switch v-model="formularioPlan.activo" />
                        Plan activo
                    </label>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="cerrar"
                            >Cancelar</Button
                        >
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="formularioPlan.processing"
                            ><Spinner
                                v-if="formularioPlan.processing"
                            />Guardar</Button
                        >
                    </DialogFooter>
                </form>

                <form
                    v-else-if="dialogo === 'refaccion'"
                    class="flex flex-col gap-4"
                    novalidate
                    @submit.prevent="
                        formularioRefaccion.submit(
                            refaccionActual
                                ? actualizarRefaccion([
                                      maquina.id,
                                      refaccionActual.id,
                                  ])
                                : guardarRefaccion(maquina.id),
                            alGuardar,
                        )
                    "
                >
                    <DialogHeader>
                        <DialogTitle>{{
                            refaccionActual
                                ? 'Editar refacción'
                                : 'Agregar refacción o accesorio'
                        }}</DialogTitle>
                        <DialogDescription>
                            Opcionalmente ligada a un artículo de inventario
                            para consultar sus existencias.
                        </DialogDescription>
                    </DialogHeader>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Tipo"
                            :error="formularioRefaccion.errors.tipo"
                            requerido
                        >
                            <select
                                :id="id"
                                v-model="formularioRefaccion.tipo"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="claseSelect"
                            >
                                <option
                                    v-for="t in opciones.tiposRefaccion"
                                    :key="t.valor"
                                    :value="t.valor"
                                >
                                    {{ t.etiqueta }}
                                </option>
                            </select>
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Número de parte"
                            :error="formularioRefaccion.errors.numero_parte"
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="formularioRefaccion.numero_parte"
                                maxlength="120"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="[claseInput, 'font-mono']"
                            />
                        </CampoFormulario>
                    </div>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre"
                        :error="formularioRefaccion.errors.nombre"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formularioRefaccion.nombre"
                            maxlength="160"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Artículo de inventario"
                        :error="
                            formularioRefaccion.errors.articulo_inventario_id
                        "
                        opcional
                    >
                        <select
                            :id="id"
                            v-model="formularioRefaccion.articulo_inventario_id"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseSelect"
                        >
                            <option value="">Sin vincular</option>
                            <option
                                v-for="a in opciones.articulos"
                                :key="a.valor"
                                :value="a.valor"
                            >
                                {{ a.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Notas"
                        :error="formularioRefaccion.errors.notas"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioRefaccion.notas"
                            maxlength="500"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <label
                        v-if="refaccionActual"
                        class="flex items-center gap-2 text-compacto"
                    >
                        <Switch v-model="formularioRefaccion.activo" />
                        Vigente
                    </label>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="cerrar"
                            >Cancelar</Button
                        >
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="formularioRefaccion.processing"
                            ><Spinner
                                v-if="formularioRefaccion.processing"
                            />Guardar</Button
                        >
                    </DialogFooter>
                </form>

                <form
                    v-else-if="dialogo === 'documento'"
                    class="flex flex-col gap-4"
                    novalidate
                    @submit.prevent="
                        formularioDocumento.submit(
                            guardarDocumento(maquina.id),
                            alGuardar,
                        )
                    "
                >
                    <DialogHeader>
                        <DialogTitle>Subir documento</DialogTitle>
                        <DialogDescription>
                            Hasta 20 MB. Las facturas solo las descarga quien
                            gestiona documentos.
                        </DialogDescription>
                    </DialogHeader>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Tipo"
                            :error="formularioDocumento.errors.tipo"
                            requerido
                        >
                            <select
                                :id="id"
                                v-model="formularioDocumento.tipo"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="claseSelect"
                            >
                                <option
                                    v-for="t in opciones.tiposDocumento"
                                    :key="t.valor"
                                    :value="t.valor"
                                >
                                    {{ t.etiqueta }}
                                </option>
                            </select>
                        </CampoFormulario>
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Nombre"
                            :error="formularioDocumento.errors.nombre"
                            opcional
                        >
                            <Input
                                :id="id"
                                v-model="formularioDocumento.nombre"
                                maxlength="160"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                :class="claseInput"
                            />
                        </CampoFormulario>
                    </div>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Archivo"
                        :error="formularioDocumento.errors.archivo"
                        requerido
                    >
                        <input
                            :id="id"
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png,.webp,.txt,.doc,.docx,.xls,.xlsx"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="text-compacto"
                            @change="elegirArchivo"
                        />
                    </CampoFormulario>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="cerrar"
                            >Cancelar</Button
                        >
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="
                                formularioDocumento.processing ||
                                formularioDocumento.archivo === null
                            "
                            ><Spinner
                                v-if="formularioDocumento.processing"
                            />Subir</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <DialogoConfirmacion
            v-model:open="confirmacionAbierta"
            :titulo="confirmacion?.titulo ?? ''"
            :descripcion="confirmacion?.descripcion"
            :texto-confirmar="confirmacion?.textoConfirmar"
            :tono="confirmacion?.tono"
            :procesando="procesando"
            @confirmar="confirmar"
        >
            <CampoFormulario
                v-if="confirmacion?.conMotivo"
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Motivo"
                :error="errorMotivo"
                requerido
            >
                <Textarea
                    :id="id"
                    v-model="motivo"
                    rows="2"
                    maxlength="500"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    class="md:text-compacto"
                />
            </CampoFormulario>
            <p v-else-if="errorMotivo" class="text-compacto text-destructive">
                {{ errorMotivo }}
            </p>
        </DialogoConfirmacion>
    </div>
</template>
