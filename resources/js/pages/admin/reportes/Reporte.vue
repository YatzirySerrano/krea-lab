<script setup lang="ts">
import { Deferred, Head, Link, usePage } from '@inertiajs/vue3';
import { Download, Printer } from '@lucide/vue';
import { computed } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import EsqueletoTabla from '@/components/admin/EsqueletoTabla.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import FiltrosReporte from '@/components/reportes/FiltrosReporte.vue';
import { consultaFiltros } from '@/components/reportes/formato';
import TablaReporte from '@/components/reportes/TablaReporte.vue';
import { Button } from '@/components/ui/button';
import { exportar, imprimir, index, show } from '@/routes/admin/reportes';
import { index as exportacionesIndex } from '@/routes/admin/reportes/exportaciones';
import type { Paginador } from '@/types';
import type { FilaReporte, PropsEncabezadoReporte } from '@/types/reportes';

const props = defineProps<
    PropsEncabezadoReporte & {
        puedeExportar: boolean;
        formatos: Record<string, string>;
        limites: { inmediato: number; maximo: number };
        resultado?: {
            filas: Paginador<FilaReporte>;
            totales: FilaReporte | null;
        };
    }
>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Reportes', href: index() }],
    },
});

const page = usePage();
const errorExportacion = computed(() => page.props.errors?.formato ?? null);
const url = computed(() => show.url(props.reporte.clave));
const consulta = computed(() => consultaFiltros(props.filtros));
const formatoNumero = new Intl.NumberFormat('es-MX');
</script>

<template>
    <Head :title="reporte.titulo" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="reporte.titulo" :descripcion="reporte.descripcion">
            <template v-if="puedeExportar" #acciones>
                <Button
                    v-for="(etiqueta, formato) in formatos"
                    :key="formato"
                    as-child
                    size="sm"
                    variant="outline"
                >
                    <a
                        :href="
                            exportar.url(reporte.clave, {
                                query: { ...consulta, formato },
                            })
                        "
                    >
                        <Download />
                        {{ etiqueta }}
                    </a>
                </Button>
                <Button as-child size="sm" variant="outline">
                    <a
                        :href="imprimir.url(reporte.clave, { query: consulta })"
                        target="_blank"
                        rel="noopener"
                    >
                        <Printer />
                        Imprimir o PDF
                    </a>
                </Button>
            </template>
        </PageHeader>

        <FiltrosReporte
            :url="url"
            :disponibles="filtrosDisponibles"
            :valores="filtros"
        />

        <div class="flex flex-col gap-3 px-4 pb-6 md:px-6">
            <Aviso v-if="errorExportacion" tono="peligro">
                {{ errorExportacion }}
            </Aviso>
            <p
                v-if="columnasOmitidas.length > 0"
                class="text-xs text-muted-foreground"
            >
                Columnas no disponibles con tus permisos:
                {{ columnasOmitidas.join(', ') }}.
            </p>

            <Deferred data="resultado">
                <template #fallback>
                    <EsqueletoTabla
                        :columnas="Math.min(columnas.length, 6)"
                        etiqueta="Calculando el reporte"
                    />
                </template>
                <template v-if="resultado">
                    <TablaReporte
                        :columnas="columnas"
                        :filas="resultado.filas.data"
                        :totales="resultado.totales"
                        :etiqueta="reporte.titulo"
                    />
                    <Paginacion :paginador="resultado.filas" />
                    <p
                        v-if="
                            puedeExportar &&
                            resultado.filas.total > limites.inmediato
                        "
                        class="text-xs text-muted-foreground"
                    >
                        Con
                        {{ formatoNumero.format(resultado.filas.total) }}
                        filas, la exportación se genera en segundo plano y te
                        avisamos en notificaciones.
                        <Link :href="exportacionesIndex()" class="underline"
                            >Ver exportaciones</Link
                        >.
                    </p>
                </template>
            </Deferred>

            <section
                v-if="reporte.notas.length > 0 || reporte.leyenda"
                class="space-y-1 text-xs text-muted-foreground"
                aria-label="Cómo se calcula"
            >
                <p v-for="nota in reporte.notas" :key="nota">{{ nota }}</p>
                <p v-if="reporte.leyenda">{{ reporte.leyenda }}</p>
            </section>
        </div>
    </div>
</template>
