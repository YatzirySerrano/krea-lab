<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import type { AusenciaCalendario } from '@/types/personal';

const props = defineProps<{
    /** Mes visible en formato `YYYY-MM`. */
    mes: string;
    ausencias: AusenciaCalendario[];
}>();

const emit = defineEmits<{ cambiarMes: [mes: string] }>();

const nombresMes = [
    'enero',
    'febrero',
    'marzo',
    'abril',
    'mayo',
    'junio',
    'julio',
    'agosto',
    'septiembre',
    'octubre',
    'noviembre',
    'diciembre',
];
const encabezados = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
const MAXIMO_POR_DIA = 3;

const anio = computed(() => Number(props.mes.slice(0, 4)));
const numeroMes = computed(() => Number(props.mes.slice(5, 7)));

const titulo = computed(
    () => `${nombresMes[numeroMes.value - 1]} de ${anio.value}`,
);

function claveMes(desplazamiento: number): string {
    const fecha = new Date(
        Date.UTC(anio.value, numeroMes.value - 1 + desplazamiento, 1),
    );

    return `${fecha.getUTCFullYear()}-${String(fecha.getUTCMonth() + 1).padStart(2, '0')}`;
}

type Celda = {
    fecha: string;
    dia: number;
    ausencias: AusenciaCalendario[];
} | null;

/** Semanas del mes (lunes primero); fechas como cadenas `Y-m-d` para comparar sin zonas horarias. */
const semanas = computed<Celda[][]>(() => {
    const diasEnMes = new Date(
        Date.UTC(anio.value, numeroMes.value, 0),
    ).getUTCDate();
    const primerDia =
        (new Date(Date.UTC(anio.value, numeroMes.value - 1, 1)).getUTCDay() +
            6) %
        7;
    const celdas: Celda[] = Array.from({ length: primerDia }, () => null);

    for (let dia = 1; dia <= diasEnMes; dia++) {
        const fecha = `${props.mes}-${String(dia).padStart(2, '0')}`;
        celdas.push({
            fecha,
            dia,
            ausencias: props.ausencias.filter(
                (a) => a.fecha_inicio <= fecha && a.fecha_fin >= fecha,
            ),
        });
    }

    while (celdas.length % 7 !== 0) {
        celdas.push(null);
    }

    const resultado: Celda[][] = [];

    for (let i = 0; i < celdas.length; i += 7) {
        resultado.push(celdas.slice(i, i + 7));
    }

    return resultado;
});
</script>

<template>
    <section class="rounded-md border bg-surface" aria-labelledby="titulo-cal">
        <div class="flex items-center justify-between gap-2 border-b px-4 py-2">
            <h2 id="titulo-cal" class="text-compacto font-medium capitalize">
                {{ titulo }}
            </h2>
            <div class="flex items-center gap-1">
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="size-7"
                    aria-label="Mes anterior"
                    @click="emit('cambiarMes', claveMes(-1))"
                >
                    <ChevronLeft />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="size-7"
                    aria-label="Mes siguiente"
                    @click="emit('cambiarMes', claveMes(1))"
                >
                    <ChevronRight />
                </Button>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[42rem] table-fixed text-xs">
                <thead class="bg-surface-sunken">
                    <tr>
                        <th
                            v-for="encabezado in encabezados"
                            :key="encabezado"
                            scope="col"
                            class="border-b px-2 py-1.5 text-left font-medium text-muted-foreground"
                        >
                            {{ encabezado }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(semana, indice) in semanas" :key="indice">
                        <td
                            v-for="(celda, posicion) in semana"
                            :key="posicion"
                            class="h-20 border-r border-b align-top last:border-r-0"
                            :class="celda ? '' : 'bg-surface-sunken/50'"
                        >
                            <div v-if="celda" class="flex flex-col gap-0.5 p-1">
                                <span
                                    class="text-muted-foreground"
                                    data-numerico
                                    >{{ celda.dia }}</span
                                >
                                <span
                                    v-for="ausencia in celda.ausencias.slice(
                                        0,
                                        MAXIMO_POR_DIA,
                                    )"
                                    :key="ausencia.id"
                                    class="truncate rounded-sm border-l-2 px-1"
                                    :class="
                                        ausencia.estado === 'aprobada'
                                            ? 'border-success bg-success-subtle text-success-foreground'
                                            : 'border-warning bg-warning-subtle text-warning-foreground'
                                    "
                                    :title="`${ausencia.empleado} · ${ausencia.tipo_etiqueta} (${ausencia.estado === 'aprobada' ? 'aprobada' : 'pendiente'})`"
                                    >{{ ausencia.empleado }}</span
                                >
                                <span
                                    v-if="
                                        celda.ausencias.length > MAXIMO_POR_DIA
                                    "
                                    class="text-muted-foreground"
                                    >+{{
                                        celda.ausencias.length - MAXIMO_POR_DIA
                                    }}
                                    más</span
                                >
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="flex flex-wrap gap-4 px-4 py-2 text-xs text-muted-foreground">
            <span class="inline-flex items-center gap-1.5"
                ><span class="size-2 rounded-full bg-success" />Aprobada</span
            >
            <span class="inline-flex items-center gap-1.5"
                ><span class="size-2 rounded-full bg-warning" />Pendiente de
                aprobación</span
            >
        </p>
    </section>
</template>
