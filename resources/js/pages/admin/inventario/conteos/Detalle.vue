<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ClipboardList, Lock, Play, Plus, Printer, Save } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { tonoEstadoConteo } from '@/components/inventario/conteos';
import {
    esNegativo,
    formatearCantidad,
    formatearCentavos,
} from '@/components/inventario/formato';
import SelectorArticulo from '@/components/inventario/SelectorArticulo.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    cancelar as rutaCancelar,
    capturar as rutaCapturar,
    cerrar as rutaCerrar,
    hoja,
    index,
    iniciar as rutaIniciar,
    show,
} from '@/routes/admin/inventario/conteos';
import { store as rutaAgregarLinea } from '@/routes/admin/inventario/conteos/lineas';
import { show as materialShow } from '@/routes/admin/inventario/materiales';
import type { BreadcrumbItem, OpcionSelector } from '@/types';
import type {
    ArticuloResumen,
    ConteoDetalle,
    LineaConteo,
} from '@/types/inventario';

const props = defineProps<{
    conteo: ConteoDetalle;
    lineas: LineaConteo[];
    permisos: {
        iniciar: boolean;
        capturar: boolean;
        cerrar: boolean;
        cancelar: boolean;
        verCostos: boolean;
    };
    ubicaciones: OpcionSelector[];
}>();

defineOptions({
    layout: (paginaProps: { conteo: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Conteos físicos', href: index() },
            {
                title: paginaProps.conteo.folio,
                href: show(paginaProps.conteo.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

const page = usePage();
const errores = computed(
    () => page.props.errors as Record<string, string | undefined>,
);
const errorAccion = computed(
    () => errores.value.estado ?? errores.value.lineas,
);

type CapturaLinea = { id: number; cantidad_contada: string; notas: string };

function capturaDesde(
    lineas: LineaConteo[],
    actuales: CapturaLinea[] = [],
): CapturaLinea[] {
    const previas = new Map(actuales.map((linea) => [linea.id, linea]));

    return lineas.map(
        (linea) =>
            previas.get(linea.id) ?? {
                id: linea.id,
                cantidad_contada: linea.cantidad_contada ?? '',
                notas: linea.notas ?? '',
            },
    );
}

const formularioCaptura = useForm({
    lineas: capturaDesde(props.lineas),
});

/**
 * Al recargar la página (p. ej. tras agregar una línea) se conservan las cantidades aún no guardadas.
 */
watch(
    () => props.lineas,
    (lineas) => {
        const nuevas = formularioCaptura.isDirty
            ? capturaDesde(lineas, formularioCaptura.lineas)
            : capturaDesde(lineas);
        formularioCaptura.lineas = nuevas;

        if (!formularioCaptura.isDirty) {
            formularioCaptura.defaults({ lineas: nuevas });
        }
    },
);

const capturaPorId = computed(
    () => new Map(formularioCaptura.lineas.map((linea) => [linea.id, linea])),
);

function capturaDe(linea: LineaConteo): CapturaLinea {
    return (
        capturaPorId.value.get(linea.id) ?? {
            id: linea.id,
            cantidad_contada: '',
            notas: '',
        }
    );
}

function errorLinea(indice: number): string | undefined {
    const propios = formularioCaptura.errors as Record<
        string,
        string | undefined
    >;

    return (
        propios[`lineas.${indice}.cantidad_contada`] ??
        propios[`lineas.${indice}.notas`] ??
        propios[`lineas.${indice}.id`]
    );
}

/**
 * Diferencia mostrada: la del servidor si la cantidad no cambió; si se editó, una vista previa
 * local (contado − teórico) que el servidor recalcula al guardar.
 */
function diferenciaVisible(linea: LineaConteo): string | null {
    const capturada = capturaDe(linea).cantidad_contada.trim();

    if (capturada === (linea.cantidad_contada ?? '')) {
        return linea.diferencia;
    }

    if (capturada === '' || linea.cantidad_teorica === null) {
        return null;
    }

    const valor = Number(capturada) - Number(linea.cantidad_teorica);

    return Number.isFinite(valor) ? valor.toFixed(4) : null;
}

const pendientes = computed(
    () =>
        formularioCaptura.lineas.filter(
            (linea) => linea.cantidad_contada.trim() === '',
        ).length,
);
const conDiferencia = computed(
    () =>
        props.lineas.filter(
            (linea) =>
                linea.diferencia !== null && Number(linea.diferencia) !== 0,
        ).length,
);
const valorDiferencias = computed(() =>
    props.permisos.verCostos
        ? props.lineas.reduce(
              (total, linea) => total + (linea.valor_diferencia_centavos ?? 0),
              0,
          )
        : null,
);

const descripcionCierre = computed(() => {
    const ajustes =
        conDiferencia.value === 1
            ? 'Se registrará 1 ajuste de inventario'
            : `Se registrarán ${conDiferencia.value} ajustes de inventario`;

    return `${ajustes} (uno por línea con diferencia), valuados al costo promedio vigente. Todas las líneas deben estar contadas. El cierre no se puede deshacer; las correcciones posteriores se hacen con un ajuste nuevo.`;
});

function guardarCaptura(): void {
    formularioCaptura
        .transform((datos) => ({
            lineas: datos.lineas.map((linea) => ({
                id: linea.id,
                cantidad_contada:
                    linea.cantidad_contada.trim() === ''
                        ? null
                        : linea.cantidad_contada.trim(),
                notas: linea.notas.trim() === '' ? null : linea.notas.trim(),
            })),
        }))
        .submit(rutaCapturar(props.conteo.id), {
            preserveScroll: true,
            onSuccess: () => {
                formularioCaptura.defaults({
                    lineas: capturaDesde(props.lineas),
                });
                formularioCaptura.reset();
            },
        });
}

const articuloNuevo = ref<ArticuloResumen | null>(null);
const formularioLinea = useForm({
    articulo_inventario_id: null as number | null,
    ubicacion_almacen_id: '',
    lote_codigo: '',
});
const errorLoteNuevo = computed(
    () => (formularioLinea.errors as Record<string, string | undefined>).lote,
);

function alElegirArticulo(seleccionado: ArticuloResumen | null): void {
    articuloNuevo.value = seleccionado;
    formularioLinea.articulo_inventario_id = seleccionado?.id ?? null;
    formularioLinea.lote_codigo = '';
}

function agregarLinea(): void {
    formularioLinea
        .transform((datos) => ({
            ...datos,
            lote_codigo: articuloNuevo.value?.controla_lotes
                ? datos.lote_codigo
                : '',
        }))
        .submit(rutaAgregarLinea(props.conteo.id), {
            preserveScroll: true,
            onSuccess: () => {
                articuloNuevo.value = null;
                formularioLinea.reset();
            },
        });
}

const dialogoIniciar = ref(false);
const dialogoCerrar = ref(false);
const procesandoAccion = ref(false);

function ejecutar(accion: 'iniciar' | 'cerrar'): void {
    const destino =
        accion === 'iniciar'
            ? rutaIniciar(props.conteo.id)
            : rutaCerrar(props.conteo.id);

    router.visit(destino, {
        preserveScroll: true,
        onStart: () => {
            procesandoAccion.value = true;
        },
        onFinish: () => {
            procesandoAccion.value = false;
            dialogoIniciar.value = false;
            dialogoCerrar.value = false;
        },
    });
}

const dialogoCancelar = ref(false);
const formularioCancelar = useForm({ motivo: '' });

function abrirCancelar(): void {
    formularioCancelar.reset();
    formularioCancelar.clearErrors();
    dialogoCancelar.value = true;
}

function cancelarConteo(): void {
    formularioCancelar.submit(rutaCancelar(props.conteo.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoCancelar.value = false;
        },
    });
}

const claseSeccion = 'rounded-md border bg-surface';
const claseEncabezado =
    'flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5';
const claseCelda = 'px-3 py-1.5 align-middle';
</script>

<template>
    <Head :title="`Conteo ${conteo.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="`Conteo físico ${conteo.folio}`">
            <template #default>
                <div class="flex flex-wrap items-center gap-3">
                    <IndicadorEstado
                        :etiqueta="conteo.estado_etiqueta"
                        :tono="tonoEstadoConteo(conteo.estado)"
                    />
                    <span class="text-compacto text-muted-foreground"
                        >{{ conteo.almacen }} ·
                        {{ conteo.ubicacion ?? 'Todo el almacén' }}</span
                    >
                </div>
            </template>
            <template #acciones>
                <Button
                    v-if="lineas.length > 0"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <a
                        :href="hoja.url(conteo.id)"
                        target="_blank"
                        rel="noopener"
                    >
                        <Printer />
                        Hoja de conteo
                    </a>
                </Button>
                <Button
                    v-if="permisos.cancelar"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="abrirCancelar"
                >
                    Cancelar conteo
                </Button>
                <Button
                    v-if="permisos.iniciar"
                    type="button"
                    size="sm"
                    @click="dialogoIniciar = true"
                >
                    <Play />
                    Iniciar conteo
                </Button>
                <Button
                    v-if="permisos.cerrar"
                    type="button"
                    size="sm"
                    :disabled="formularioCaptura.isDirty"
                    :title="
                        formularioCaptura.isDirty
                            ? 'Guarda las cantidades antes de cerrar.'
                            : undefined
                    "
                    @click="dialogoCerrar = true"
                >
                    <Lock />
                    Cerrar y ajustar
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso v-if="errorAccion" tono="peligro">{{ errorAccion }}</Aviso>
            <Aviso v-if="conteo.estado === 'borrador'" tono="info">
                Al iniciar el conteo se copia la existencia actual de cada
                artículo con saldo en
                {{ conteo.ubicacion ?? conteo.almacen }}. Evita movimientos en
                esa zona mientras se cuenta.
            </Aviso>
            <Aviso
                v-if="
                    conteo.estado === 'cancelado' && conteo.motivo_cancelacion
                "
                tono="advertencia"
            >
                Cancelado: {{ conteo.motivo_cancelacion }}
            </Aviso>

            <section :class="claseSeccion" aria-labelledby="seccion-resumen">
                <div :class="claseEncabezado">
                    <h2 id="seccion-resumen" class="text-compacto font-medium">
                        Resumen
                    </h2>
                </div>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-6"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">Creado</dt>
                        <dd>
                            {{ conteo.creado ?? '—' }}
                            <span
                                v-if="conteo.creador"
                                class="block text-xs text-muted-foreground"
                                >{{ conteo.creador }}</span
                            >
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Iniciado</dt>
                        <dd>
                            {{ conteo.iniciado ?? '—' }}
                            <span
                                v-if="conteo.iniciador"
                                class="block text-xs text-muted-foreground"
                                >{{ conteo.iniciador }}</span
                            >
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Cerrado</dt>
                        <dd>
                            {{ conteo.cerrado ?? '—' }}
                            <span
                                v-if="conteo.cerrador"
                                class="block text-xs text-muted-foreground"
                                >{{ conteo.cerrador }}</span
                            >
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Líneas</dt>
                        <dd data-numerico>
                            {{ lineas.length - pendientes }} de
                            {{ lineas.length }} contadas
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Con diferencia
                        </dt>
                        <dd data-numerico>{{ conDiferencia }}</dd>
                    </div>
                    <div v-if="valorDiferencias !== null">
                        <dt class="text-xs text-muted-foreground">
                            Valor neto de diferencias
                        </dt>
                        <dd
                            data-numerico
                            :class="
                                valorDiferencias < 0
                                    ? 'text-danger-foreground'
                                    : ''
                            "
                        >
                            {{ formatearCentavos(valorDiferencias) }}
                        </dd>
                    </div>
                    <div
                        v-if="conteo.notas"
                        class="sm:col-span-3 lg:col-span-6"
                    >
                        <dt class="text-xs text-muted-foreground">Notas</dt>
                        <dd class="whitespace-pre-line">{{ conteo.notas }}</dd>
                    </div>
                </dl>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-hoja">
                <div :class="claseEncabezado">
                    <div>
                        <h2 id="seccion-hoja" class="text-compacto font-medium">
                            Hoja de conteo
                        </h2>
                        <p
                            v-if="permisos.capturar"
                            class="text-xs text-muted-foreground"
                        >
                            Captura lo contado (cero si no hay piezas) y guarda.
                            Puedes guardar varias veces antes de cerrar.
                        </p>
                    </div>
                    <Button
                        v-if="permisos.capturar && lineas.length > 0"
                        type="button"
                        size="sm"
                        :disabled="
                            formularioCaptura.processing ||
                            !formularioCaptura.isDirty
                        "
                        @click="guardarCaptura"
                    >
                        <Spinner v-if="formularioCaptura.processing" />
                        <Save v-else />
                        Guardar cantidades
                    </Button>
                </div>

                <EstadoVacio
                    v-if="lineas.length === 0"
                    :icono="ClipboardList"
                    :titulo="
                        conteo.estado === 'borrador'
                            ? 'La hoja se genera al iniciar el conteo'
                            : 'Sin líneas'
                    "
                    descripcion="Se incluyen los artículos con existencia distinta de cero; los encontrados sin registro se agregan abajo."
                />
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-compacto">
                        <caption class="sr-only">
                            Líneas del conteo físico
                        </caption>
                        <thead
                            class="border-b bg-muted/40 text-left text-xs text-muted-foreground"
                        >
                            <tr>
                                <th scope="col" :class="claseCelda">
                                    Ubicación
                                </th>
                                <th scope="col" :class="claseCelda">
                                    Artículo
                                </th>
                                <th scope="col" :class="claseCelda">Lote</th>
                                <th
                                    scope="col"
                                    :class="[claseCelda, 'text-right']"
                                >
                                    Teórico
                                </th>
                                <th
                                    scope="col"
                                    :class="[claseCelda, 'text-right']"
                                >
                                    Contado
                                </th>
                                <th
                                    scope="col"
                                    :class="[claseCelda, 'text-right']"
                                >
                                    Diferencia
                                </th>
                                <th
                                    v-if="permisos.verCostos"
                                    scope="col"
                                    :class="[claseCelda, 'text-right']"
                                >
                                    Valor
                                </th>
                                <th scope="col" :class="claseCelda">Notas</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="(linea, indice) in lineas"
                                :key="linea.id"
                            >
                                <td
                                    :class="[
                                        claseCelda,
                                        'font-mono text-xs whitespace-nowrap',
                                    ]"
                                >
                                    {{ linea.ubicacion ?? '—' }}
                                </td>
                                <td :class="claseCelda">
                                    <Link
                                        v-if="linea.material_id"
                                        :href="materialShow(linea.material_id)"
                                        class="hover:underline"
                                        >{{ linea.articulo }}</Link
                                    >
                                    <span v-else>{{ linea.articulo }}</span>
                                    <span
                                        v-if="linea.sku"
                                        class="block font-mono text-xs text-muted-foreground"
                                        >{{ linea.sku }}</span
                                    >
                                </td>
                                <td :class="[claseCelda, 'whitespace-nowrap']">
                                    <span class="font-mono text-xs">{{
                                        linea.lote ?? '—'
                                    }}</span>
                                    <span
                                        v-if="linea.caducidad"
                                        class="block text-xs text-muted-foreground"
                                        >Cad. {{ linea.caducidad }}</span
                                    >
                                </td>
                                <td
                                    :class="[
                                        claseCelda,
                                        'text-right whitespace-nowrap tabular-nums',
                                    ]"
                                >
                                    {{
                                        formatearCantidad(
                                            linea.cantidad_teorica,
                                        )
                                    }}
                                    <span
                                        class="text-xs text-muted-foreground"
                                        >{{ linea.unidad }}</span
                                    >
                                </td>
                                <td :class="[claseCelda, 'w-32 text-right']">
                                    <template v-if="permisos.capturar">
                                        <Input
                                            v-model="
                                                capturaDe(linea)
                                                    .cantidad_contada
                                            "
                                            inputmode="decimal"
                                            autocomplete="off"
                                            :aria-label="`Cantidad contada de ${linea.articulo}${linea.lote ? `, lote ${linea.lote}` : ''}`"
                                            :aria-invalid="
                                                errorLinea(indice)
                                                    ? true
                                                    : undefined
                                            "
                                            class="h-7 text-right tabular-nums md:text-compacto"
                                        />
                                        <p
                                            v-if="errorLinea(indice)"
                                            class="mt-1 text-left text-xs text-danger-foreground"
                                        >
                                            {{ errorLinea(indice) }}
                                        </p>
                                    </template>
                                    <span v-else class="tabular-nums">{{
                                        formatearCantidad(
                                            linea.cantidad_contada,
                                        )
                                    }}</span>
                                </td>
                                <td
                                    :class="[
                                        claseCelda,
                                        'text-right whitespace-nowrap tabular-nums',
                                    ]"
                                >
                                    <span
                                        :class="
                                            esNegativo(diferenciaVisible(linea))
                                                ? 'text-danger-foreground'
                                                : Number(
                                                        diferenciaVisible(
                                                            linea,
                                                        ) ?? 0,
                                                    ) > 0
                                                  ? 'text-success-foreground'
                                                  : ''
                                        "
                                        >{{
                                            Number(
                                                diferenciaVisible(linea) ?? 0,
                                            ) > 0
                                                ? '+'
                                                : ''
                                        }}{{
                                            formatearCantidad(
                                                diferenciaVisible(linea),
                                            )
                                        }}</span
                                    >
                                    <span
                                        v-if="linea.movimiento_id"
                                        class="block text-xs text-muted-foreground"
                                        >Ajustado</span
                                    >
                                </td>
                                <td
                                    v-if="permisos.verCostos"
                                    :class="[
                                        claseCelda,
                                        'text-right whitespace-nowrap tabular-nums',
                                    ]"
                                >
                                    {{
                                        formatearCentavos(
                                            linea.valor_diferencia_centavos,
                                        )
                                    }}
                                </td>
                                <td :class="[claseCelda, 'min-w-40']">
                                    <Input
                                        v-if="permisos.capturar"
                                        v-model="capturaDe(linea).notas"
                                        maxlength="255"
                                        autocomplete="off"
                                        :aria-label="`Notas de ${linea.articulo}`"
                                        class="h-7 md:text-compacto"
                                    />
                                    <span
                                        v-else
                                        class="block max-w-xs truncate"
                                        :title="linea.notas ?? undefined"
                                        >{{ linea.notas ?? '—' }}</span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section
                v-if="permisos.capturar"
                :class="claseSeccion"
                aria-labelledby="seccion-agregar"
            >
                <div :class="claseEncabezado">
                    <div>
                        <h2
                            id="seccion-agregar"
                            class="text-compacto font-medium"
                        >
                            Agregar artículo encontrado
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Para piezas que aparecen en el almacén sin
                            existencia registrada. Entra con teórico cero.
                        </p>
                    </div>
                </div>
                <form
                    class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4"
                    novalidate
                    @submit.prevent="agregarLinea"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Artículo"
                        :error="formularioLinea.errors.articulo_inventario_id"
                        requerido
                        class="sm:col-span-2"
                    >
                        <SelectorArticulo
                            :id="id"
                            :model-value="articuloNuevo"
                            :invalido="invalido"
                            :described-by="describedBy"
                            @update:model-value="alElegirArticulo"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-if="ubicaciones.length > 0"
                        v-slot="{ id }"
                        etiqueta="Ubicación"
                        :error="formularioLinea.errors.ubicacion_almacen_id"
                        :opcional="!conteo.ubicacion"
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="formularioLinea.ubicacion_almacen_id"
                            :opciones="ubicaciones"
                            etiqueta="Ubicación"
                            texto-todos="Sin ubicación específica"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-if="articuloNuevo?.controla_lotes"
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Lote"
                        :error="
                            formularioLinea.errors.lote_codigo ?? errorLoteNuevo
                        "
                        ayuda="Si no existe, se registra."
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formularioLinea.lote_codigo"
                            autocomplete="off"
                            maxlength="60"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 font-mono uppercase md:text-compacto"
                        />
                    </CampoFormulario>
                    <div class="flex items-end sm:col-span-2 lg:col-span-4">
                        <Button
                            type="submit"
                            variant="outline"
                            size="sm"
                            :disabled="
                                formularioLinea.processing ||
                                formularioLinea.articulo_inventario_id === null
                            "
                        >
                            <Spinner v-if="formularioLinea.processing" />
                            <Plus v-else />
                            Agregar a la hoja
                        </Button>
                    </div>
                </form>
            </section>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoIniciar"
            titulo="¿Iniciar el conteo?"
            descripcion="Se congela la existencia teórica actual y se genera la hoja de conteo. Después ya no se puede cambiar el almacén ni la ubicación."
            texto-confirmar="Iniciar conteo"
            :procesando="procesandoAccion"
            @confirmar="ejecutar('iniciar')"
        />

        <DialogoConfirmacion
            v-model:open="dialogoCerrar"
            titulo="¿Cerrar el conteo?"
            :descripcion="descripcionCierre"
            texto-confirmar="Cerrar y ajustar"
            tono="peligro"
            :procesando="procesandoAccion"
            @confirmar="ejecutar('cerrar')"
        />

        <DialogoConfirmacion
            v-model:open="dialogoCancelar"
            titulo="¿Cancelar el conteo?"
            descripcion="No se registra ningún ajuste. La cancelación no se puede deshacer."
            texto-confirmar="Cancelar conteo"
            texto-cancelar="Volver"
            tono="peligro"
            :procesando="formularioCancelar.processing"
            @confirmar="cancelarConteo"
        >
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Motivo"
                :error="formularioCancelar.errors.motivo"
                requerido
            >
                <Textarea
                    :id="id"
                    v-model="formularioCancelar.motivo"
                    rows="3"
                    maxlength="500"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    class="md:text-compacto"
                />
            </CampoFormulario>
        </DialogoConfirmacion>
    </div>
</template>
