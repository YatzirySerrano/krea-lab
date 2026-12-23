<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Copy,
    FileText,
    GitBranch,
    Pencil,
    Send,
    ShoppingBag,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import {
    claseInput,
    claseSeccion,
    claseTituloSeccion,
} from '@/components/finanzas/estados';
import { formatearCantidad } from '@/components/inventario/formato';
import { tonoPosventa } from '@/components/posventa/estados';
import LineaTiempo from '@/components/posventa/LineaTiempo.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import {
    cancelar as rutaCancelar,
    convertir as rutaConvertir,
    documento,
    edit,
    enviar as rutaEnviar,
    index,
    show,
    versionar as rutaVersionar,
} from '@/routes/admin/comercial/cotizaciones';
import { show as pedidoShow } from '@/routes/admin/comercial/pedidos';
import type { BreadcrumbItem } from '@/types';
import type { CotizacionDetalle, EventoPosventa } from '@/types/posventa';

const props = defineProps<{
    cotizacion: CotizacionDetalle;
    eventos: EventoPosventa[];
    versiones: {
        id: number;
        version: number;
        estado: string;
        estado_etiqueta: string;
        total_centavos: number;
    }[];
    enlacePublico: string | null;
    verCostos: boolean;
    verMargen: boolean;
    permisos: {
        editar: boolean;
        enviar: boolean;
        versionar: boolean;
        cancelar: boolean;
        convertir: boolean;
    };
}>();

defineOptions({
    layout: (p: { cotizacion: { id: number; folio: string } }) => ({
        breadcrumbs: [
            { title: 'Cotizaciones', href: index() },
            { title: p.cotizacion.folio, href: show(p.cotizacion.id) },
        ] satisfies BreadcrumbItem[],
    }),
});

const page = usePage();
const errorAccion = computed(() => {
    const errores = page.props.errors as Record<string, string | undefined>;

    return (
        errores.estado ??
        errores.cotizacion ??
        errores.correo ??
        errores.lineas ??
        errores.descuento_centavos ??
        errores.vigente_hasta
    );
});

const dialogoEnviar = ref(false);
const formularioEnviar = useForm({
    correo: props.cotizacion.cliente_datos.correo ?? '',
});

function enviar(): void {
    formularioEnviar.submit(rutaEnviar(props.cotizacion.id), {
        preserveScroll: true,
        onSuccess: () => (dialogoEnviar.value = false),
    });
}

const procesando = ref(false);

function accion(ruta: ReturnType<typeof rutaVersionar>): void {
    router.visit(ruta, {
        preserveScroll: true,
        onStart: () => (procesando.value = true),
        onFinish: () => (procesando.value = false),
    });
}

const dialogoConvertir = ref(false);
const dialogoCancelar = ref(false);
const formularioCancelar = useForm({ motivo: '' });

function cancelar(): void {
    formularioCancelar.submit(rutaCancelar(props.cotizacion.id), {
        preserveScroll: true,
        onSuccess: () => (dialogoCancelar.value = false),
    });
}

const copiado = ref(false);

async function copiarEnlace(): Promise<void> {
    if (props.enlacePublico) {
        await navigator.clipboard.writeText(props.enlacePublico);
        copiado.value = true;
    }
}
</script>

<template>
    <Head :title="`Cotización ${cotizacion.folio}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="`Cotización ${cotizacion.folio}`">
            <template #default>
                <div class="flex flex-wrap items-center gap-3">
                    <IndicadorEstado
                        :etiqueta="cotizacion.estado_etiqueta"
                        :tono="tonoPosventa(cotizacion.estado)"
                    />
                    <span class="text-compacto text-muted-foreground">{{
                        cotizacion.cliente
                    }}</span>
                </div>
            </template>
            <template #acciones>
                <Button
                    v-if="permisos.cancelar"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="text-danger-foreground hover:bg-danger-subtle hover:text-danger-foreground"
                    @click="dialogoCancelar = true"
                >
                    Cancelar
                </Button>
                <Button as-child variant="outline" size="sm">
                    <Link :href="documento(cotizacion.id)"
                        ><FileText />Documento</Link
                    >
                </Button>
                <Button
                    v-if="permisos.editar"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link :href="edit(cotizacion.id)"><Pencil />Editar</Link>
                </Button>
                <Button
                    v-if="permisos.versionar"
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="procesando"
                    @click="accion(rutaVersionar(cotizacion.id))"
                >
                    <GitBranch />Nueva versión
                </Button>
                <Button
                    v-if="permisos.enviar"
                    type="button"
                    size="sm"
                    @click="dialogoEnviar = true"
                >
                    <Send />Enviar al cliente
                </Button>
                <Button
                    v-if="permisos.convertir"
                    type="button"
                    size="sm"
                    @click="dialogoConvertir = true"
                >
                    <ShoppingBag />Convertir a pedido
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso v-if="errorAccion" tono="peligro">{{ errorAccion }}</Aviso>
            <Aviso
                v-if="cotizacion.motivo_rechazo"
                tono="advertencia"
                titulo="El cliente la rechazó"
                >{{ cotizacion.motivo_rechazo }}</Aviso
            >
            <Aviso
                v-if="cotizacion.motivo_cancelacion"
                tono="advertencia"
                titulo="Cancelada"
                >{{ cotizacion.motivo_cancelacion }}</Aviso
            >

            <section
                v-if="enlacePublico"
                :class="claseSeccion"
                class="flex flex-wrap items-center gap-2 px-4 py-3 text-compacto"
            >
                <span class="text-muted-foreground"
                    >Enlace de consulta para el cliente (vence con la
                    cotización):</span
                >
                <Input
                    :model-value="enlacePublico"
                    readonly
                    :class="[claseInput, 'min-w-0 flex-1 font-mono text-xs']"
                    aria-label="Enlace de consulta"
                />
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    @click="copiarEnlace"
                >
                    <Copy />{{ copiado ? 'Copiado' : 'Copiar' }}
                </Button>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-resumen">
                <h2 id="seccion-resumen" :class="claseTituloSeccion">
                    {{ cotizacion.titulo }}
                </h2>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-3 lg:grid-cols-6"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Vigente hasta
                        </dt>
                        <dd>{{ cotizacion.vigente_hasta }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Enviada</dt>
                        <dd>
                            {{ cotizacion.enviada ?? '—' }}
                            <span
                                v-if="cotizacion.correo_envio"
                                class="block text-xs text-muted-foreground"
                                >{{ cotizacion.correo_envio }}</span
                            >
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Respuesta</dt>
                        <dd>
                            {{ cotizacion.respondida ?? '—' }}
                            <span
                                v-if="cotizacion.respuesta_ip"
                                class="block font-mono text-xs text-muted-foreground"
                                >IP {{ cotizacion.respuesta_ip }}</span
                            >
                        </dd>
                    </div>
                    <div v-if="cotizacion.pedido">
                        <dt class="text-xs text-muted-foreground">Pedido</dt>
                        <dd>
                            <Link
                                :href="pedidoShow(cotizacion.pedido.id)"
                                class="font-mono hover:underline"
                                >{{ cotizacion.pedido.folio }}</Link
                            >
                        </dd>
                    </div>
                    <div v-if="verCostos">
                        <dt class="text-xs text-muted-foreground">
                            Costo estándar
                        </dt>
                        <dd data-numerico>
                            {{
                                cotizacion.costo_estandar_centavos == null
                                    ? 'Incompleto'
                                    : formatearCentavos(
                                          cotizacion.costo_estandar_centavos,
                                      )
                            }}
                        </dd>
                    </div>
                    <div v-if="verMargen">
                        <dt class="text-xs text-muted-foreground">Margen</dt>
                        <dd data-numerico>{{ cotizacion.margen ?? '—' }}</dd>
                    </div>
                    <div v-if="cotizacion.descripcion" class="sm:col-span-3">
                        <dt class="text-xs text-muted-foreground">
                            Descripción
                        </dt>
                        <dd class="whitespace-pre-line">
                            {{ cotizacion.descripcion }}
                        </dd>
                    </div>
                    <div v-if="cotizacion.notas_internas" class="sm:col-span-3">
                        <dt class="text-xs text-muted-foreground">
                            Notas internas
                        </dt>
                        <dd class="whitespace-pre-line">
                            {{ cotizacion.notas_internas }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-lineas">
                <h2 id="seccion-lineas" :class="claseTituloSeccion">Líneas</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-compacto">
                        <thead class="border-b text-xs text-muted-foreground">
                            <tr>
                                <th scope="col" class="px-4 py-2 font-medium">
                                    Concepto
                                </th>
                                <th
                                    scope="col"
                                    class="px-4 py-2 text-right font-medium"
                                >
                                    Cantidad
                                </th>
                                <th
                                    scope="col"
                                    class="px-4 py-2 text-right font-medium"
                                >
                                    Precio
                                </th>
                                <th
                                    scope="col"
                                    class="px-4 py-2 text-right font-medium"
                                >
                                    Descuento
                                </th>
                                <th
                                    v-if="verCostos"
                                    scope="col"
                                    class="px-4 py-2 text-right font-medium"
                                >
                                    Costo estándar
                                </th>
                                <th
                                    v-if="verMargen"
                                    scope="col"
                                    class="px-4 py-2 text-right font-medium"
                                >
                                    Margen
                                </th>
                                <th
                                    scope="col"
                                    class="px-4 py-2 text-right font-medium"
                                >
                                    Total
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="linea in cotizacion.lineas"
                                :key="linea.id"
                            >
                                <td class="px-4 py-2">
                                    {{ linea.descripcion }}
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        ><span
                                            v-if="linea.sku"
                                            class="font-mono"
                                            >{{ linea.sku }} · </span
                                        >{{ linea.concepto }}</span
                                    >
                                    <span
                                        v-for="detalle in linea.personalizacion"
                                        :key="detalle"
                                        class="block text-xs"
                                        >{{ detalle }}</span
                                    >
                                </td>
                                <td class="px-4 py-2 text-right" data-numerico>
                                    {{ formatearCantidad(linea.cantidad) }}
                                </td>
                                <td class="px-4 py-2 text-right" data-numerico>
                                    {{
                                        formatearCentavos(
                                            linea.precio_unitario_centavos,
                                        )
                                    }}
                                </td>
                                <td class="px-4 py-2 text-right" data-numerico>
                                    {{
                                        formatearCentavos(
                                            linea.descuento_centavos,
                                        )
                                    }}
                                </td>
                                <td
                                    v-if="verCostos"
                                    class="px-4 py-2 text-right"
                                    data-numerico
                                >
                                    {{
                                        linea.costo_centavos == null
                                            ? '—'
                                            : formatearCentavos(
                                                  linea.costo_centavos,
                                              )
                                    }}
                                </td>
                                <td
                                    v-if="verMargen"
                                    class="px-4 py-2 text-right"
                                    data-numerico
                                >
                                    {{ linea.margen ?? '—' }}
                                </td>
                                <td class="px-4 py-2 text-right" data-numerico>
                                    {{
                                        formatearCentavos(linea.total_centavos)
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <dl
                    class="flex flex-col items-end gap-1 border-t px-4 py-3 text-compacto"
                    aria-label="Totales de la cotización"
                >
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Subtotal</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{
                                formatearCentavos(cotizacion.subtotal_centavos)
                            }}
                        </dd>
                    </div>
                    <div class="flex gap-6">
                        <dt class="text-muted-foreground">Impuestos</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{
                                formatearCentavos(cotizacion.impuesto_centavos)
                            }}
                        </dd>
                    </div>
                    <div class="flex gap-6 font-medium">
                        <dt>Total</dt>
                        <dd data-numerico class="w-32 text-right">
                            {{ formatearCentavos(cotizacion.total_centavos) }}
                        </dd>
                    </div>
                </dl>
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section
                    :class="claseSeccion"
                    aria-labelledby="seccion-versiones"
                >
                    <h2 id="seccion-versiones" :class="claseTituloSeccion">
                        Versiones
                    </h2>
                    <ul class="divide-y text-compacto">
                        <li
                            v-for="version in versiones"
                            :key="version.id"
                            class="flex items-center justify-between gap-3 px-4 py-2"
                        >
                            <Link
                                :href="show(version.id)"
                                class="font-mono hover:underline"
                                :aria-current="
                                    version.id === cotizacion.id
                                        ? 'page'
                                        : undefined
                                "
                                >v{{ version.version }}</Link
                            >
                            <span class="flex items-center gap-3">
                                <IndicadorEstado
                                    :etiqueta="version.estado_etiqueta"
                                    :tono="tonoPosventa(version.estado)"
                                />
                                <span data-numerico>{{
                                    formatearCentavos(version.total_centavos)
                                }}</span>
                            </span>
                        </li>
                    </ul>
                </section>
                <LineaTiempo :eventos="eventos" />
            </div>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoEnviar"
            titulo="Enviar la cotización"
            descripcion="El cliente recibirá un enlace firmado para consultarla, aceptarla o rechazarla sin iniciar sesión. Después de enviarla ya no se edita."
            texto-confirmar="Enviar"
            :procesando="formularioEnviar.processing"
            @confirmar="enviar"
        >
            <CampoFormulario
                v-slot="{ id, invalido, describedBy }"
                etiqueta="Correo del destinatario"
                :error="formularioEnviar.errors.correo"
                requerido
            >
                <Input
                    :id="id"
                    v-model="formularioEnviar.correo"
                    type="email"
                    :class="claseInput"
                    :aria-invalid="invalido || undefined"
                    :aria-describedby="describedBy"
                />
            </CampoFormulario>
        </DialogoConfirmacion>

        <DialogoConfirmacion
            v-model:open="dialogoConvertir"
            titulo="¿Convertir a pedido?"
            descripcion="Se crea y confirma un pedido con las líneas y precios de esta versión. Solo puede hacerse una vez."
            texto-confirmar="Convertir"
            :procesando="procesando"
            @confirmar="accion(rutaConvertir(cotizacion.id))"
        />

        <DialogoConfirmacion
            v-model:open="dialogoCancelar"
            titulo="¿Cancelar la cotización?"
            texto-confirmar="Cancelar cotización"
            texto-cancelar="Volver"
            tono="peligro"
            :procesando="formularioCancelar.processing"
            @confirmar="cancelar"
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
