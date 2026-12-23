<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Scale, Stethoscope, X } from '@lucide/vue';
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
    cancelar as rutaCancelar,
    diagnosticar as rutaDiagnosticar,
    evidencias as rutaEvidencias,
    index,
    rechazar as rutaRechazar,
    resolver as rutaResolver,
    show,
} from '@/routes/admin/posventa/garantias';
import type { BreadcrumbItem, OpcionSelector } from '@/types';
import type {
    EventoPosventa,
    EvidenciaPosventa,
    ReclamacionDetalle,
} from '@/types/posventa';

const props = defineProps<{
    reclamacion: ReclamacionDetalle;
    eventos: EventoPosventa[];
    evidencias: EvidenciaPosventa[];
    resoluciones: OpcionSelector[];
    verCostos: boolean;
    permisos: {
        diagnosticar: boolean;
        rechazar: boolean;
        resolver: boolean;
        cancelar: boolean;
        adjuntar: boolean;
        nota_credito: boolean;
    };
}>();

defineOptions({
    layout: (p: { reclamacion: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Garantías', href: index() },
            { title: p.reclamacion.folio, href: show(p.reclamacion.id) },
        ] satisfies BreadcrumbItem[],
    }),
});

const page = usePage();
const errorAccion = computed(() => {
    const errores = page.props.errors as Record<string, string | undefined>;

    return errores.estado ?? errores.reclamacion ?? errores.garantia;
});

const dialogoDiagnostico = ref(false);
const formularioDiagnostico = useForm({ diagnostico: '' });

function diagnosticar(): void {
    formularioDiagnostico.submit(rutaDiagnosticar(props.reclamacion.id), {
        preserveScroll: true,
        onSuccess: () => (dialogoDiagnostico.value = false),
    });
}

const dialogoMotivo = ref<'rechazar' | 'cancelar' | null>(null);
const formularioMotivo = useForm({ motivo: '' });

function abrirMotivo(tipo: 'rechazar' | 'cancelar'): void {
    formularioMotivo.reset();
    formularioMotivo.clearErrors();
    dialogoMotivo.value = tipo;
}

function enviarMotivo(): void {
    const ruta =
        dialogoMotivo.value === 'rechazar'
            ? rutaRechazar(props.reclamacion.id)
            : rutaCancelar(props.reclamacion.id);
    formularioMotivo.submit(ruta, {
        preserveScroll: true,
        onSuccess: () => (dialogoMotivo.value = null),
    });
}

const dialogoResolver = ref(false);
const formularioResolver = useForm({ resolucion: '', detalle: '', costo: '' });
const resolucionesDisponibles = computed(() =>
    props.resoluciones.filter(
        (r) => r.valor !== 'nota_credito' || props.permisos.nota_credito,
    ),
);

function resolver(): void {
    formularioResolver
        .transform((datos) => ({
            ...datos,
            costo: datos.resolucion === 'reparacion' ? datos.costo : null,
        }))
        .submit(rutaResolver(props.reclamacion.id), {
            preserveScroll: true,
            onSuccess: () => (dialogoResolver.value = false),
        });
}

const descripcionResolucion: Record<string, string> = {
    reparacion:
        'Se repara la pieza del cliente. Puedes registrar el costo de la reparación.',
    reposicion:
        'Sale del inventario una pieza nueva al costo promedio vigente; ese es el costo de la garantía.',
    nota_credito:
        'Se emite una nota de crédito por la cantidad reclamada; la pieza defectuosa no regresa al inventario.',
};
</script>

<template>
    <Head :title="`Garantía ${reclamacion.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="`Reclamación ${reclamacion.folio}`">
            <template #default>
                <div class="flex flex-wrap items-center gap-3">
                    <IndicadorEstado
                        :etiqueta="reclamacion.estado_etiqueta"
                        :tono="tonoPosventa(reclamacion.estado)"
                    />
                    <span class="text-compacto text-muted-foreground"
                        >{{ reclamacion.cliente }} ·
                        {{ reclamacion.origen }}</span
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
                <Button
                    v-if="permisos.rechazar"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="abrirMotivo('rechazar')"
                >
                    <X />Rechazar
                </Button>
                <Button
                    v-if="
                        permisos.diagnosticar &&
                        reclamacion.estado === 'solicitada'
                    "
                    type="button"
                    size="sm"
                    @click="dialogoDiagnostico = true"
                >
                    <Stethoscope />Diagnosticar
                </Button>
                <Button
                    v-if="permisos.resolver"
                    type="button"
                    size="sm"
                    @click="dialogoResolver = true"
                >
                    <Scale />Resolver
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso v-if="errorAccion" tono="peligro">{{ errorAccion }}</Aviso>
            <Aviso
                v-if="reclamacion.motivo_rechazo"
                tono="peligro"
                titulo="Rechazada"
                >{{ reclamacion.motivo_rechazo }}</Aviso
            >
            <Aviso
                v-if="reclamacion.motivo_cancelacion"
                tono="advertencia"
                titulo="Cancelada"
                >{{ reclamacion.motivo_cancelacion }}</Aviso
            >

            <section :class="claseSeccion" aria-labelledby="seccion-resumen">
                <h2 id="seccion-resumen" :class="claseTituloSeccion">
                    Resumen
                </h2>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-6"
                >
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-muted-foreground">Producto</dt>
                        <dd>
                            {{ reclamacion.producto }} ·
                            {{ formatearCantidad(reclamacion.cantidad) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Venta</dt>
                        <dd>
                            <Link
                                :href="ventaShow(reclamacion.venta_id)"
                                class="font-mono hover:underline"
                                >{{ reclamacion.garantia.venta }}</Link
                            >
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Vigencia</dt>
                        <dd>
                            {{ reclamacion.garantia.dias_vigencia }} días ·
                            vence {{ reclamacion.garantia.vence }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Resolución
                        </dt>
                        <dd>{{ reclamacion.resolucion ?? '—' }}</dd>
                    </div>
                    <div v-if="verCostos">
                        <dt class="text-xs text-muted-foreground">
                            Costo de la garantía
                        </dt>
                        <dd data-numerico>
                            {{
                                reclamacion.costo_centavos == null
                                    ? '—'
                                    : formatearCentavos(
                                          reclamacion.costo_centavos,
                                      )
                            }}
                        </dd>
                    </div>
                    <div class="sm:col-span-3">
                        <dt class="text-xs text-muted-foreground">
                            Falla reportada
                        </dt>
                        <dd class="whitespace-pre-line">
                            {{ reclamacion.descripcion_falla }}
                        </dd>
                    </div>
                    <div v-if="reclamacion.diagnostico" class="sm:col-span-3">
                        <dt class="text-xs text-muted-foreground">
                            Diagnóstico
                        </dt>
                        <dd class="whitespace-pre-line">
                            {{ reclamacion.diagnostico }}
                        </dd>
                    </div>
                    <div
                        v-if="reclamacion.detalle_resolucion"
                        class="sm:col-span-3"
                    >
                        <dt class="text-xs text-muted-foreground">
                            Detalle de la resolución
                        </dt>
                        <dd class="whitespace-pre-line">
                            {{ reclamacion.detalle_resolucion }}
                        </dd>
                    </div>
                    <div v-if="reclamacion.nota_credito">
                        <dt class="text-xs text-muted-foreground">
                            Nota de crédito
                        </dt>
                        <dd>
                            <Link
                                :href="notaShow(reclamacion.nota_credito.id)"
                                class="font-mono hover:underline"
                                >{{ reclamacion.nota_credito.folio }}</Link
                            >
                        </dd>
                    </div>
                </dl>
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <ListaEvidencias
                    :evidencias="evidencias"
                    :ruta-subir="
                        permisos.adjuntar
                            ? rutaEvidencias(reclamacion.id)
                            : null
                    "
                />
                <LineaTiempo :eventos="eventos" />
            </div>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoDiagnostico"
            titulo="Registrar diagnóstico"
            texto-confirmar="Guardar diagnóstico"
            :procesando="formularioDiagnostico.processing"
            @confirmar="diagnosticar"
        >
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Diagnóstico"
                :error="formularioDiagnostico.errors.diagnostico"
                requerido
            >
                <Textarea
                    :id="id"
                    v-model="formularioDiagnostico.diagnostico"
                    rows="4"
                    maxlength="1000"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                    class="md:text-compacto"
                />
            </CampoFormulario>
        </DialogoConfirmacion>

        <DialogoConfirmacion
            :open="dialogoMotivo !== null"
            :titulo="
                dialogoMotivo === 'rechazar'
                    ? '¿Rechazar la reclamación?'
                    : '¿Cancelar la reclamación?'
            "
            descripcion="El cliente verá el motivo en su portal."
            :texto-confirmar="
                dialogoMotivo === 'rechazar'
                    ? 'Rechazar'
                    : 'Cancelar reclamación'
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
            v-model:open="dialogoResolver"
            titulo="Resolver la reclamación"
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
                v-if="
                    formularioResolver.resolucion === 'reparacion' && verCostos
                "
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Costo de la reparación (MXN)"
                :error="formularioResolver.errors.costo"
                opcional
            >
                <Input
                    :id="id"
                    v-model="formularioResolver.costo"
                    inputmode="decimal"
                    class="h-8 w-40"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                />
            </CampoFormulario>
            <CampoFormulario
                v-slot="{ id }"
                etiqueta="Detalle para el cliente"
                opcional
            >
                <Textarea
                    :id="id"
                    v-model="formularioResolver.detalle"
                    rows="3"
                    maxlength="1000"
                    class="md:text-compacto"
                />
            </CampoFormulario>
        </DialogoConfirmacion>
    </div>
</template>
