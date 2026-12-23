<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Check, PackageCheck, Scale, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import {
    claseSeccion,
    claseTituloSeccion,
} from '@/components/finanzas/estados';
import { formatearCantidad } from '@/components/inventario/formato';
import { tonoPosventa } from '@/components/posventa/estados';
import LineaTiempo from '@/components/posventa/LineaTiempo.vue';
import ListaEvidencias from '@/components/posventa/ListaEvidencias.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { show as notaShow } from '@/routes/admin/comercial/notas-credito';
import { show as ventaShow } from '@/routes/admin/comercial/ventas';
import {
    aprobar as rutaAprobar,
    cancelar as rutaCancelar,
    evidencias as rutaEvidencias,
    index,
    rechazar as rutaRechazar,
    recibir as rutaRecibir,
    resolver as rutaResolver,
    show,
} from '@/routes/admin/posventa/devoluciones';
import type { BreadcrumbItem, OpcionSelector } from '@/types';
import type {
    DevolucionDetalle,
    EventoPosventa,
    EvidenciaPosventa,
} from '@/types/posventa';

const props = defineProps<{
    devolucion: DevolucionDetalle;
    eventos: EventoPosventa[];
    evidencias: EvidenciaPosventa[];
    cobros: (OpcionSelector & { monto_centavos: number })[];
    condiciones: OpcionSelector[];
    resoluciones: OpcionSelector[];
    permisos: {
        autorizar: boolean;
        recibir: boolean;
        resolver: boolean;
        cancelar: boolean;
        adjuntar: boolean;
        nota_credito: boolean;
        reembolsar: boolean;
    };
}>();

defineOptions({
    layout: (p: { devolucion: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Devoluciones', href: index() },
            { title: p.devolucion.folio, href: show(p.devolucion.id) },
        ] satisfies BreadcrumbItem[],
    }),
});

const page = usePage();
const errorAccion = computed(() => {
    const errores = page.props.errors as Record<string, string | undefined>;

    return (
        errores.estado ??
        errores.devolucion ??
        errores.pago_id ??
        errores.resolucion ??
        errores.lineas
    );
});

const formularioAprobar = useForm({ notas: '' });
const dialogoAprobar = ref(false);

function aprobar(): void {
    formularioAprobar.submit(rutaAprobar(props.devolucion.id), {
        preserveScroll: true,
        onSuccess: () => (dialogoAprobar.value = false),
    });
}

const formularioMotivo = useForm({ motivo: '' });
const dialogoMotivo = ref<'rechazar' | 'cancelar' | null>(null);

function abrirMotivo(tipo: 'rechazar' | 'cancelar'): void {
    formularioMotivo.reset();
    formularioMotivo.clearErrors();
    dialogoMotivo.value = tipo;
}

function enviarMotivo(): void {
    const ruta =
        dialogoMotivo.value === 'rechazar'
            ? rutaRechazar(props.devolucion.id)
            : rutaCancelar(props.devolucion.id);
    formularioMotivo.submit(ruta, {
        preserveScroll: true,
        onSuccess: () => (dialogoMotivo.value = null),
    });
}

const dialogoRecibir = ref(false);
const formularioRecibir = useForm({
    lineas: [] as {
        linea_devolucion_id: number;
        cantidad_recibida: string;
        condicion: string;
        notas: string;
    }[],
});

function abrirRecibir(): void {
    formularioRecibir.clearErrors();
    formularioRecibir.lineas = props.devolucion.lineas.map((l) => ({
        linea_devolucion_id: l.id,
        cantidad_recibida: l.cantidad,
        condicion: '',
        notas: '',
    }));
    dialogoRecibir.value = true;
}

function recibir(): void {
    formularioRecibir.submit(rutaRecibir(props.devolucion.id), {
        preserveScroll: true,
        onSuccess: () => (dialogoRecibir.value = false),
    });
}

const errorRecibir = computed(() =>
    Object.values(
        formularioRecibir.errors as Record<string, string | undefined>,
    ).find(Boolean),
);

const resolucionesDisponibles = computed(() =>
    props.resoluciones.filter((r) => {
        if (r.valor === 'reembolso') {
            return (
                props.permisos.nota_credito &&
                props.permisos.reembolsar &&
                props.cobros.length > 0
            );
        }

        return r.valor === 'nota_credito' ? props.permisos.nota_credito : true;
    }),
);

const dialogoResolver = ref(false);
const formularioResolver = useForm({ resolucion: '', pago_id: '', notas: '' });

function abrirResolver(): void {
    formularioResolver.reset();
    formularioResolver.clearErrors();
    formularioResolver.pago_id = props.cobros[0]?.valor ?? '';
    dialogoResolver.value = true;
}

function resolver(): void {
    formularioResolver
        .transform((datos) => ({
            ...datos,
            pago_id: datos.resolucion === 'reembolso' ? datos.pago_id : null,
        }))
        .submit(rutaResolver(props.devolucion.id), {
            preserveScroll: true,
            onSuccess: () => (dialogoResolver.value = false),
        });
}

const descripcionResolucion: Record<string, string> = {
    nota_credito:
        'Se emite una nota de crédito por lo recibido; queda como saldo a favor del cliente. Lo revendible regresa al inventario al costo promedio y lo demás se registra como merma.',
    reembolso:
        'Se emite la nota de crédito por lo recibido y se reembolsa ese importe al cobro original.',
    reposicion:
        'Lo recibido regresa al inventario (o a merma) y sale una pieza nueva de reposición. No genera nota de crédito.',
};
</script>

<template>
    <Head :title="`Devolución ${devolucion.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="`Devolución ${devolucion.folio}`">
            <template #default>
                <div class="flex flex-wrap items-center gap-3">
                    <IndicadorEstado
                        :etiqueta="devolucion.estado_etiqueta"
                        :tono="tonoPosventa(devolucion.estado)"
                    />
                    <span class="text-compacto text-muted-foreground"
                        >{{ devolucion.cliente }} ·
                        {{ devolucion.origen }}</span
                    >
                </div>
            </template>
            <template #acciones>
                <Button
                    v-if="permisos.cancelar"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                    @click="abrirMotivo('cancelar')"
                >
                    Cancelar
                </Button>
                <template v-if="permisos.autorizar">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="abrirMotivo('rechazar')"
                    >
                        <X />Rechazar
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        @click="dialogoAprobar = true"
                    >
                        <Check />Aprobar
                    </Button>
                </template>
                <Button
                    v-if="permisos.recibir"
                    type="button"
                    size="sm"
                    @click="abrirRecibir"
                >
                    <PackageCheck />Registrar recepción
                </Button>
                <Button
                    v-if="permisos.resolver"
                    type="button"
                    size="sm"
                    @click="abrirResolver"
                >
                    <Scale />Resolver
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso v-if="errorAccion" tono="peligro">{{ errorAccion }}</Aviso>
            <Aviso
                v-if="devolucion.motivo_rechazo"
                tono="peligro"
                titulo="Rechazada"
                >{{ devolucion.motivo_rechazo }}</Aviso
            >
            <Aviso
                v-if="devolucion.motivo_cancelacion"
                tono="advertencia"
                titulo="Cancelada"
                >{{ devolucion.motivo_cancelacion }}</Aviso
            >

            <section :class="claseSeccion" aria-labelledby="seccion-resumen">
                <h2 id="seccion-resumen" :class="claseTituloSeccion">
                    Resumen
                </h2>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-6"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">Venta</dt>
                        <dd>
                            <Link
                                :href="ventaShow(devolucion.venta_id)"
                                class="font-mono hover:underline"
                                >{{ devolucion.venta }}</Link
                            >
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Solicitada
                        </dt>
                        <dd>{{ devolucion.fecha }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Motivo</dt>
                        <dd>{{ devolucion.motivo }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Fin de la ventana
                        </dt>
                        <dd>
                            {{ devolucion.fin_ventana ?? 'Sin configurar' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Preferencia del cliente
                        </dt>
                        <dd>{{ devolucion.resolucion_solicitada ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Resolución
                        </dt>
                        <dd>{{ devolucion.resolucion ?? '—' }}</dd>
                    </div>
                    <div class="sm:col-span-3">
                        <dt class="text-xs text-muted-foreground">
                            Descripción
                        </dt>
                        <dd class="whitespace-pre-line">
                            {{ devolucion.descripcion }}
                        </dd>
                    </div>
                    <div v-if="devolucion.notas_internas" class="sm:col-span-3">
                        <dt class="text-xs text-muted-foreground">
                            Notas internas
                        </dt>
                        <dd class="whitespace-pre-line">
                            {{ devolucion.notas_internas }}
                        </dd>
                    </div>
                    <div v-if="devolucion.nota_credito">
                        <dt class="text-xs text-muted-foreground">
                            Nota de crédito
                        </dt>
                        <dd>
                            <Link
                                :href="notaShow(devolucion.nota_credito.id)"
                                class="font-mono hover:underline"
                                >{{ devolucion.nota_credito.folio }}</Link
                            >
                            ·
                            {{
                                formatearCentavos(
                                    devolucion.nota_credito.total_centavos,
                                )
                            }}
                        </dd>
                    </div>
                    <div v-if="devolucion.reembolso">
                        <dt class="text-xs text-muted-foreground">Reembolso</dt>
                        <dd>
                            {{
                                formatearCentavos(
                                    devolucion.reembolso.monto_centavos,
                                )
                            }}
                            <span
                                v-if="devolucion.reembolso.pago"
                                class="font-mono text-muted-foreground"
                                >· {{ devolucion.reembolso.pago }}</span
                            >
                        </dd>
                    </div>
                </dl>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-lineas">
                <h2 id="seccion-lineas" :class="claseTituloSeccion">
                    Productos
                </h2>
                <table class="w-full text-left text-compacto">
                    <thead class="border-b text-xs text-muted-foreground">
                        <tr>
                            <th scope="col" class="px-4 py-2 font-medium">
                                Producto
                            </th>
                            <th
                                scope="col"
                                class="px-4 py-2 text-right font-medium"
                            >
                                Solicitado
                            </th>
                            <th
                                scope="col"
                                class="px-4 py-2 text-right font-medium"
                            >
                                Recibido
                            </th>
                            <th scope="col" class="px-4 py-2 font-medium">
                                Condición
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="linea in devolucion.lineas" :key="linea.id">
                            <td class="px-4 py-2">
                                {{ linea.descripcion }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                    ><span v-if="linea.sku" class="font-mono">{{
                                        linea.sku
                                    }}</span>
                                    · vendido
                                    {{
                                        formatearCantidad(
                                            linea.cantidad_vendida,
                                        )
                                    }}<template v-if="linea.es_personalizado">
                                        · personalizado</template
                                    ></span
                                >
                                <span
                                    v-if="linea.notas_inspeccion"
                                    class="block text-xs"
                                    >{{ linea.notas_inspeccion }}</span
                                >
                            </td>
                            <td class="px-4 py-2 text-right" data-numerico>
                                {{ formatearCantidad(linea.cantidad) }}
                            </td>
                            <td class="px-4 py-2 text-right" data-numerico>
                                {{
                                    linea.cantidad_recibida === null
                                        ? '—'
                                        : formatearCantidad(
                                              linea.cantidad_recibida,
                                          )
                                }}
                            </td>
                            <td class="px-4 py-2">
                                {{ linea.condicion_etiqueta ?? '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <ListaEvidencias
                    :evidencias="evidencias"
                    :ruta-subir="
                        permisos.adjuntar ? rutaEvidencias(devolucion.id) : null
                    "
                />
                <LineaTiempo :eventos="eventos" />
            </div>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoAprobar"
            titulo="¿Aprobar la devolución?"
            descripcion="El cliente podrá enviar o entregar el producto. La resolución se decide al recibirlo."
            texto-confirmar="Aprobar"
            :procesando="formularioAprobar.processing"
            @confirmar="aprobar"
        >
            <CampoFormulario v-slot="{ id }" etiqueta="Notas internas" opcional>
                <Textarea
                    :id="id"
                    v-model="formularioAprobar.notas"
                    rows="2"
                    maxlength="1000"
                    class="md:text-compacto"
                />
            </CampoFormulario>
        </DialogoConfirmacion>

        <DialogoConfirmacion
            :open="dialogoMotivo !== null"
            :titulo="
                dialogoMotivo === 'rechazar'
                    ? '¿Rechazar la devolución?'
                    : '¿Cancelar la devolución?'
            "
            descripcion="El cliente verá el motivo en su portal. No se puede deshacer."
            :texto-confirmar="
                dialogoMotivo === 'rechazar'
                    ? 'Rechazar'
                    : 'Cancelar devolución'
            "
            texto-cancelar="Volver"
            tono="peligro"
            :procesando="formularioMotivo.processing"
            @update:open="
                (abierto: boolean) => !abierto && (dialogoMotivo = null)
            "
            @confirmar="enviarMotivo"
        >
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Motivo"
                :error="formularioMotivo.errors.motivo"
                requerido
            >
                <Textarea
                    :id="id"
                    v-model="formularioMotivo.motivo"
                    rows="3"
                    maxlength="500"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    class="md:text-compacto"
                />
            </CampoFormulario>
        </DialogoConfirmacion>

        <DialogoConfirmacion
            v-model:open="dialogoRecibir"
            titulo="Registrar recepción e inspección"
            descripcion="Indica cuánto llegó de cada producto y si se puede revender. La resolución se aplica después."
            texto-confirmar="Registrar recepción"
            :procesando="formularioRecibir.processing"
            @confirmar="recibir"
        >
            <Aviso v-if="errorRecibir" tono="peligro">{{ errorRecibir }}</Aviso>
            <div
                v-for="(linea, indice) in formularioRecibir.lineas"
                :key="linea.linea_devolucion_id"
                class="grid gap-2 rounded-md border p-3 text-compacto"
            >
                <p class="font-medium">
                    {{ devolucion.lineas[indice]?.descripcion }}
                </p>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label class="grid gap-1">
                        <span class="text-xs text-muted-foreground"
                            >Cantidad recibida</span
                        >
                        <Input
                            v-model="linea.cantidad_recibida"
                            inputmode="decimal"
                            class="h-8"
                        />
                    </label>
                    <div class="grid gap-1">
                        <span class="text-xs text-muted-foreground"
                            >Condición</span
                        >
                        <SelectorFiltro
                            v-model="linea.condicion"
                            :opciones="condiciones"
                            etiqueta="Condición del producto recibido"
                            texto-todos="Selecciona"
                        />
                    </div>
                </div>
                <Input
                    v-model="linea.notas"
                    class="h-8"
                    maxlength="500"
                    placeholder="Notas de inspección (opcional)"
                    aria-label="Notas de inspección"
                />
            </div>
        </DialogoConfirmacion>

        <DialogoConfirmacion
            v-model:open="dialogoResolver"
            titulo="Resolver la devolución"
            texto-confirmar="Aplicar resolución"
            :procesando="formularioResolver.processing"
            @confirmar="resolver"
        >
            <CampoFormulario
                etiqueta="Resolución"
                :error="formularioResolver.errors.resolucion"
                requerido
            >
                <SelectorFiltro
                    v-model="formularioResolver.resolucion"
                    :opciones="resolucionesDisponibles"
                    etiqueta="Resolución"
                    texto-todos="Selecciona"
                />
            </CampoFormulario>
            <p
                v-if="formularioResolver.resolucion"
                class="text-xs text-muted-foreground"
            >
                {{ descripcionResolucion[formularioResolver.resolucion] }}
            </p>
            <CampoFormulario
                v-if="formularioResolver.resolucion === 'reembolso'"
                etiqueta="Cobro a reembolsar"
                :error="formularioResolver.errors.pago_id"
                requerido
            >
                <SelectorFiltro
                    v-model="formularioResolver.pago_id"
                    :opciones="cobros"
                    etiqueta="Cobro original"
                    texto-todos="Selecciona el cobro"
                />
            </CampoFormulario>
            <CampoFormulario v-slot="{ id }" etiqueta="Notas" opcional>
                <Textarea
                    :id="id"
                    v-model="formularioResolver.notas"
                    rows="2"
                    maxlength="1000"
                    class="md:text-compacto"
                />
            </CampoFormulario>
        </DialogoConfirmacion>
    </div>
</template>
