<script setup lang="ts">
import { formatearCentavos } from '@/components/catalogo/importes';
import ComprobanteImpreso from '@/components/finanzas/ComprobanteImpreso.vue';
import { formatearCantidad } from '@/components/inventario/formato';
import type { Emisor } from '@/types/finanzas';
import type { CotizacionDetalle } from '@/types/posventa';

/**
 * Documento imprimible de una cotización (ERP, portal y consulta pública). Nunca muestra costos ni notas internas;
 * la leyenda de no-CFDI la entrega el servidor. Se imprime con `@media print` desde el navegador.
 */
defineProps<{
    cotizacion: CotizacionDetalle;
    emisor: Emisor;
    leyenda: string;
}>();

defineSlots<{ default?: () => unknown }>();
</script>

<template>
    <ComprobanteImpreso
        titulo="Cotización"
        :folio="cotizacion.folio"
        :fecha="cotizacion.enviada ?? cotizacion.fecha"
        :emisor="emisor"
        :leyenda="leyenda"
    >
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <p class="text-xs text-muted-foreground">Para</p>
                <p class="font-medium">
                    {{
                        cotizacion.cliente_datos.razon_social ||
                        cotizacion.cliente_datos.nombre
                    }}
                </p>
                <p
                    v-if="cotizacion.cliente_datos.rfc"
                    class="font-mono text-xs"
                >
                    RFC {{ cotizacion.cliente_datos.rfc }}
                </p>
                <p
                    v-if="cotizacion.cliente_datos.correo"
                    class="text-xs text-muted-foreground"
                >
                    {{ cotizacion.cliente_datos.correo }}
                </p>
            </div>
            <div class="sm:text-right">
                <p class="text-xs text-muted-foreground">Vigente hasta</p>
                <p class="font-medium">{{ cotizacion.vigente_hasta }}</p>
                <p class="text-xs text-muted-foreground">
                    Versión {{ cotizacion.version }}
                </p>
            </div>
        </div>

        <div>
            <h2 class="text-base font-semibold">{{ cotizacion.titulo }}</h2>
            <p
                v-if="cotizacion.descripcion"
                class="mt-1 whitespace-pre-line text-muted-foreground"
            >
                {{ cotizacion.descripcion }}
            </p>
        </div>

        <table class="w-full text-left">
            <thead class="border-b text-xs text-muted-foreground">
                <tr>
                    <th scope="col" class="py-1.5 font-medium">Concepto</th>
                    <th scope="col" class="py-1.5 text-right font-medium">
                        Cantidad
                    </th>
                    <th scope="col" class="py-1.5 text-right font-medium">
                        Precio
                    </th>
                    <th scope="col" class="py-1.5 text-right font-medium">
                        Importe
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y">
                <tr v-for="linea in cotizacion.lineas" :key="linea.id">
                    <td class="py-2 align-top">
                        <span>{{ linea.descripcion }}</span>
                        <span
                            v-for="detalle in linea.personalizacion"
                            :key="detalle"
                            class="block text-xs text-muted-foreground"
                            >{{ detalle }}</span
                        >
                    </td>
                    <td class="py-2 text-right align-top" data-numerico>
                        {{ formatearCantidad(linea.cantidad) }}
                    </td>
                    <td class="py-2 text-right align-top" data-numerico>
                        {{ formatearCentavos(linea.precio_unitario_centavos) }}
                    </td>
                    <td class="py-2 text-right align-top" data-numerico>
                        {{ formatearCentavos(linea.total_centavos) }}
                    </td>
                </tr>
            </tbody>
        </table>

        <dl class="ml-auto flex w-full max-w-xs flex-col gap-1">
            <div
                v-if="cotizacion.descuento_centavos > 0"
                class="flex justify-between"
            >
                <dt class="text-muted-foreground">Descuentos</dt>
                <dd data-numerico>
                    −{{ formatearCentavos(cotizacion.descuento_centavos) }}
                </dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-muted-foreground">Subtotal</dt>
                <dd data-numerico>
                    {{ formatearCentavos(cotizacion.subtotal_centavos) }}
                </dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-muted-foreground">Impuestos</dt>
                <dd data-numerico>
                    {{ formatearCentavos(cotizacion.impuesto_centavos) }}
                </dd>
            </div>
            <div class="flex justify-between border-t pt-1 font-semibold">
                <dt>Total</dt>
                <dd data-numerico>
                    {{ formatearCentavos(cotizacion.total_centavos) }} MXN
                </dd>
            </div>
        </dl>

        <div v-if="cotizacion.condiciones">
            <h3 class="text-xs font-medium text-muted-foreground">
                Condiciones
            </h3>
            <p class="mt-1 whitespace-pre-line">
                {{ cotizacion.condiciones }}
            </p>
        </div>

        <slot />
    </ComprobanteImpreso>
</template>
