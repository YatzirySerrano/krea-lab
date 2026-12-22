<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Lock } from '@lucide/vue';
import { computed, ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import DialogoConfirmacion from '@/components/admin/DialogoConfirmacion.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { formatearCentavos } from '@/components/catalogo/importes';
import DialogoMotivo from '@/components/finanzas/DialogoMotivo.vue';
import {
    claseImporte,
    claseInput,
    claseSeccion,
    claseTituloSeccion,
    tonoEstado,
} from '@/components/finanzas/estados';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cerrar, index, reabrir, show } from '@/routes/admin/finanzas/periodos';
import { store as guardarPresupuesto } from '@/routes/admin/finanzas/periodos/presupuestos';
import type { BreadcrumbItem, ColumnaTabla, OpcionSelector } from '@/types';

type FilaPresupuesto = {
    categoria_id: number;
    categoria: string;
    tipo_resultado: string;
    presupuesto_centavos: number;
    real_centavos: number;
    diferencia_centavos: number;
};

const props = defineProps<{
    periodo: {
        id: number;
        nombre: string;
        estado: string;
        estado_etiqueta: string;
        resumen: Record<string, unknown> | null;
    };
    eventos: {
        id: number;
        accion: string;
        motivo: string | null;
        usuario: string | null;
        fecha: string | null;
    }[];
    presupuesto: FilaPresupuesto[];
    categorias: OpcionSelector[];
    permisos: { cerrar: boolean; reabrir: boolean; presupuestar: boolean };
}>();

defineOptions({
    layout: (p: { periodo: { id: number; nombre: string } }) => ({
        breadcrumbs: [
            { title: 'Periodos', href: index() },
            { title: p.periodo.nombre, href: show(p.periodo.id) },
        ] satisfies BreadcrumbItem[],
    }),
});

const columnasPresupuesto: ColumnaTabla[] = [
    { clave: 'categoria', titulo: 'Categoría' },
    { clave: 'tipo_resultado', titulo: 'Tipo', ocultarEnMovil: true },
    {
        clave: 'presupuesto_centavos',
        titulo: 'Presupuesto',
        alineacion: 'derecha',
    },
    { clave: 'real_centavos', titulo: 'Real', alineacion: 'derecha' },
    {
        clave: 'diferencia_centavos',
        titulo: 'Diferencia',
        alineacion: 'derecha',
    },
];

const instantanea = computed(() => {
    const r = props.periodo.resumen;

    if (!r) {
        return [];
    }

    const claves: [string, string][] = [
        ['ventas_netas', 'Ventas netas'],
        ['utilidad_bruta', 'Utilidad bruta'],
        ['utilidad_operativa', 'Utilidad operativa'],
        ['resultado_gerencial', 'Resultado gerencial'],
        ['cobros', 'Cobros'],
        ['cuentas_por_cobrar', 'Por cobrar al cierre'],
        ['cuentas_por_pagar', 'Por pagar al cierre'],
        ['inventario', 'Inventario al cierre'],
    ];

    return claves
        .filter(([clave]) => typeof r[clave] === 'number')
        .map(([clave, titulo]) => ({
            clave,
            titulo,
            monto: r[clave] as number,
        }));
});

const dialogoCerrar = ref(false);
const cerrando = ref(false);
const dialogoReabrir = ref(false);

function cerrarPeriodo(): void {
    router.visit(cerrar(props.periodo.id), {
        preserveScroll: true,
        onStart: () => (cerrando.value = true),
        onFinish: () => {
            cerrando.value = false;
            dialogoCerrar.value = false;
        },
    });
}

const formularioPresupuesto = useForm({
    categoria_financiera_id: '',
    monto: '',
    notas: '',
});

function presupuestar(): void {
    formularioPresupuesto.submit(guardarPresupuesto(props.periodo.id), {
        preserveScroll: true,
        onSuccess: () => formularioPresupuesto.reset(),
    });
}

const page = usePage();
const errorAccion = computed(
    () => (page.props.errors as Record<string, string | undefined>).periodo,
);
</script>

<template>
    <Head :title="`Periodo ${periodo.nombre}`" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="`Periodo ${periodo.nombre}`">
            <template #default>
                <IndicadorEstado
                    :etiqueta="periodo.estado_etiqueta"
                    :tono="tonoEstado(periodo.estado)"
                />
            </template>
            <template #acciones>
                <Button
                    v-if="permisos.reabrir"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="dialogoReabrir = true"
                    >Reabrir</Button
                >
                <Button
                    v-if="permisos.cerrar"
                    type="button"
                    size="sm"
                    @click="dialogoCerrar = true"
                    ><Lock />Cerrar periodo</Button
                >
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-6 md:px-6">
            <Aviso v-if="errorAccion" tono="peligro">{{ errorAccion }}</Aviso>

            <section
                v-if="instantanea.length > 0"
                :class="claseSeccion"
                aria-labelledby="seccion-instantanea"
            >
                <h2 id="seccion-instantanea" :class="claseTituloSeccion">
                    Instantánea al cierre
                </h2>
                <dl
                    class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-4"
                >
                    <div v-for="dato in instantanea" :key="dato.clave">
                        <dt class="text-xs text-muted-foreground">
                            {{ dato.titulo }}
                        </dt>
                        <dd data-numerico :class="claseImporte(dato.monto)">
                            {{ formatearCentavos(dato.monto) }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section
                :class="claseSeccion"
                aria-labelledby="seccion-presupuesto"
            >
                <h2 id="seccion-presupuesto" :class="claseTituloSeccion">
                    Presupuesto contra real
                </h2>
                <DataTable
                    :columnas="columnasPresupuesto"
                    :filas="presupuesto"
                    etiqueta="Presupuesto contra real"
                    titulo-vacio="Sin presupuesto para este periodo"
                >
                    <template #celda-presupuesto_centavos="{ fila }">{{
                        formatearCentavos(fila.presupuesto_centavos)
                    }}</template>
                    <template #celda-real_centavos="{ fila }">{{
                        formatearCentavos(fila.real_centavos)
                    }}</template>
                    <template #celda-diferencia_centavos="{ fila }">
                        <span
                            :class="
                                fila.diferencia_centavos > 0
                                    ? 'text-danger-foreground'
                                    : ''
                            "
                            >{{
                                formatearCentavos(fila.diferencia_centavos)
                            }}</span
                        >
                    </template>
                </DataTable>
                <form
                    v-if="permisos.presupuestar"
                    class="grid gap-3 border-t p-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto] sm:items-end"
                    @submit.prevent="presupuestar"
                >
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Categoría"
                        :error="
                            formularioPresupuesto.errors.categoria_financiera_id
                        "
                        requerido
                    >
                        <SelectorFiltro
                            :id="id"
                            v-model="
                                formularioPresupuesto.categoria_financiera_id
                            "
                            :opciones="categorias"
                            etiqueta="Categoría"
                            texto-todos="Selecciona…"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Monto presupuestado (MXN)"
                        :error="formularioPresupuesto.errors.monto"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formularioPresupuesto.monto"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="formularioPresupuesto.processing"
                        >Guardar presupuesto</Button
                    >
                </form>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-eventos">
                <h2 id="seccion-eventos" :class="claseTituloSeccion">
                    Historial
                </h2>
                <ol class="divide-y text-compacto">
                    <li
                        v-for="evento in eventos"
                        :key="evento.id"
                        class="flex flex-wrap justify-between gap-2 px-4 py-2"
                    >
                        <span
                            >{{ evento.accion
                            }}<span
                                v-if="evento.motivo"
                                class="text-muted-foreground"
                            >
                                · {{ evento.motivo }}</span
                            ></span
                        >
                        <span class="text-xs text-muted-foreground"
                            >{{ evento.usuario ?? 'Sistema' }} ·
                            {{ evento.fecha }}</span
                        >
                    </li>
                    <li
                        v-if="eventos.length === 0"
                        class="px-4 py-3 text-muted-foreground"
                    >
                        Sin eventos.
                    </li>
                </ol>
            </section>
        </div>

        <DialogoConfirmacion
            v-model:open="dialogoCerrar"
            :titulo="`¿Cerrar ${periodo.nombre}?`"
            descripcion="Se guarda una instantánea de los indicadores y el periodo deja de aceptar registros. Reabrir requiere un permiso sensible y un motivo."
            texto-confirmar="Cerrar periodo"
            :procesando="cerrando"
            @confirmar="cerrarPeriodo"
        />

        <DialogoMotivo
            v-model:open="dialogoReabrir"
            :ruta="reabrir(periodo.id)"
            :titulo="`¿Reabrir ${periodo.nombre}?`"
            descripcion="Los registros nuevos en un periodo reabierto cambian cifras ya reportadas. La reapertura queda auditada."
            texto-confirmar="Reabrir periodo"
            tono="neutro"
        />
    </div>
</template>
