<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Printer } from '@lucide/vue';
import { computed } from 'vue';
import { consultaFiltros } from '@/components/reportes/formato';
import TablaReporte from '@/components/reportes/TablaReporte.vue';
import { Button } from '@/components/ui/button';
import { show } from '@/routes/admin/reportes';
import type { FilaReporte, PropsEncabezadoReporte } from '@/types/reportes';

/**
 * Vista imprimible del reporte (carta, horizontal) para imprimir o guardar
 * como PDF desde el navegador. Sin el layout del ERP: una lista vacía de
 * layouts sustituye al predeterminado de `admin/`.
 */
defineOptions({ layout: [] });

const props = defineProps<
    PropsEncabezadoReporte & {
        filas: FilaReporte[];
        totales: FilaReporte | null;
        truncado: boolean;
        limite: number;
        empresa: Partial<
            Record<
                | 'nombre_comercial'
                | 'razon_social'
                | 'rfc'
                | 'domicilio_fiscal'
                | 'telefono'
                | 'correo_contacto',
                string | null
            >
        >;
        generado: { fecha: string | null; usuario: string };
    }
>();

const nombreEmpresa = computed(
    () => props.empresa.nombre_comercial || props.empresa.razon_social || null,
);

const contacto = computed(() =>
    [props.empresa.telefono, props.empresa.correo_contacto]
        .filter((valor): valor is string => !!valor)
        .join(' · '),
);

function imprimir(): void {
    window.print();
}
</script>

<template>
    <div class="hoja mx-auto max-w-6xl bg-background p-6 text-foreground">
        <Head :title="`${reporte.titulo} — impresión`" />

        <div
            class="no-imprimir mb-6 flex flex-wrap items-center justify-between gap-2"
        >
            <Button as-child variant="ghost" size="sm">
                <Link
                    :href="
                        show(reporte.clave, { query: consultaFiltros(filtros) })
                    "
                >
                    <ArrowLeft />
                    Volver al reporte
                </Link>
            </Button>
            <Button type="button" size="sm" @click="imprimir">
                <Printer />
                Imprimir o guardar PDF
            </Button>
        </div>

        <header class="mb-4 border-b pb-3">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="text-xs">
                    <p v-if="nombreEmpresa" class="text-sm font-semibold">
                        {{ nombreEmpresa }}
                    </p>
                    <p
                        v-if="
                            empresa.razon_social &&
                            empresa.razon_social !== nombreEmpresa
                        "
                    >
                        {{ empresa.razon_social }}
                    </p>
                    <p v-if="empresa.rfc">RFC {{ empresa.rfc }}</p>
                    <p v-if="empresa.domicilio_fiscal">
                        {{ empresa.domicilio_fiscal }}
                    </p>
                    <p v-if="contacto">{{ contacto }}</p>
                </div>
                <div class="text-right text-xs text-muted-foreground">
                    <p>Generado: {{ generado.fecha }}</p>
                    <p>Por: {{ generado.usuario }}</p>
                </div>
            </div>
            <h1 class="mt-3 text-lg font-semibold">{{ reporte.titulo }}</h1>
            <p class="text-xs text-muted-foreground">
                {{ reporte.descripcion }}
            </p>
            <dl
                v-if="descripcionFiltros.length > 0"
                class="mt-2 flex flex-wrap gap-x-6 gap-y-1 text-xs"
            >
                <div
                    v-for="filtro in descripcionFiltros"
                    :key="filtro.etiqueta"
                    class="flex gap-1"
                >
                    <dt class="text-muted-foreground">
                        {{ filtro.etiqueta }}:
                    </dt>
                    <dd>{{ filtro.valor }}</dd>
                </div>
            </dl>
        </header>

        <p v-if="truncado" class="mb-2 text-xs font-medium">
            Se muestran las primeras {{ limite }} filas; los totales son del
            reporte completo. Para el detalle completo exporta a Excel o CSV.
        </p>

        <TablaReporte
            :columnas="columnas"
            :filas="filas"
            :totales="totales"
            :etiqueta="reporte.titulo"
            impresion
        />

        <footer class="mt-4 space-y-1 text-[10px] text-muted-foreground">
            <p v-if="columnasOmitidas.length > 0">
                Columnas omitidas por permisos:
                {{ columnasOmitidas.join(', ') }}.
            </p>
            <p v-for="nota in reporte.notas" :key="nota">{{ nota }}</p>
            <p v-if="reporte.leyenda" class="font-medium text-foreground">
                {{ reporte.leyenda }}
            </p>
            <p>Importes en pesos mexicanos (MXN).</p>
        </footer>
    </div>
</template>

<style scoped>
@media print {
    .no-imprimir {
        display: none !important;
    }

    .hoja {
        max-width: none;
        padding: 0;
        background: #fff;
        color: #000;
    }

    :deep(thead) {
        display: table-header-group;
    }

    :deep(.fila) {
        break-inside: avoid;
        page-break-inside: avoid;
    }

    :deep(tr),
    :deep(tfoot tr) {
        border-color: #000;
    }
}

@page {
    size: letter landscape;
    margin: 10mm;
}
</style>
