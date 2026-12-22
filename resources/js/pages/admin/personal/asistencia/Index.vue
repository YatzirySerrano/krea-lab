<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Clock, LogIn } from '@lucide/vue';
import { computed, ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import Paginacion from '@/components/admin/Paginacion.vue';
import SelectorFiltro from '@/components/admin/SelectorFiltro.vue';
import { claseSelect, formatearMinutos } from '@/components/personal/formato';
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
import {
    index,
    salida,
    store,
    update,
} from '@/routes/admin/personal/asistencia';
import { show as empleadoShow } from '@/routes/admin/personal/empleados';
import type { ColumnaTabla, OpcionSelector, Paginador } from '@/types';
import type { RegistroAsistencia } from '@/types/personal';

const props = defineProps<{
    registros: Paginador<RegistroAsistencia>;
    abiertos: RegistroAsistencia[];
    filtros: {
        desde: string;
        hasta: string;
        empleado: string;
        departamento: string;
    };
    opciones: {
        empleados: OpcionSelector[];
        departamentos: OpcionSelector[];
    };
    ahoraLocal: string;
    puedeRegistrar: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Asistencia', href: index() }],
    },
});

function filtrar(cambios: Partial<typeof props.filtros>): void {
    const consulta = Object.fromEntries(
        Object.entries({ ...props.filtros, ...cambios }).filter(
            ([, valor]) => valor !== '',
        ),
    );

    router.get(index.url(), consulta, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const columnas = computed<ColumnaTabla[]>(() => [
    { clave: 'empleado', titulo: 'Empleado' },
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'entrada', titulo: 'Entrada' },
    { clave: 'salida', titulo: 'Salida' },
    { clave: 'minutos', titulo: 'Tiempo', alineacion: 'derecha' },
    { clave: 'origen_etiqueta', titulo: 'Origen', ocultarEnMovil: true },
    ...(props.puedeRegistrar
        ? [
              {
                  clave: 'acciones',
                  titulo: '',
                  alineacion: 'derecha' as const,
                  ancho: '1%',
              },
          ]
        : []),
]);

/* Alta, salida y corrección */
type Modo = 'alta' | 'salida' | 'correccion';

const modo = ref<Modo>('alta');
const registroActual = ref<RegistroAsistencia | null>(null);
const dialogo = ref(false);
const formulario = useForm({
    empleado_id: '',
    entrada: '',
    salida: '',
    notas: '',
});

function abrir(nuevo: Modo, registro: RegistroAsistencia | null = null): void {
    modo.value = nuevo;
    registroActual.value = registro;
    formulario.defaults({
        empleado_id: '',
        entrada: registro?.entrada_local ?? props.ahoraLocal,
        salida:
            nuevo === 'salida'
                ? props.ahoraLocal
                : (registro?.salida_local ?? ''),
        notas: '',
    });
    formulario.reset();
    formulario.clearErrors();
    dialogo.value = true;
}

function guardar(): void {
    const opciones = {
        preserveScroll: true,
        onSuccess: () => {
            dialogo.value = false;
        },
    };

    if (modo.value === 'alta') {
        formulario.transform((datos) => datos).submit(store(), opciones);

        return;
    }

    if (registroActual.value === null) {
        return;
    }

    if (modo.value === 'salida') {
        formulario
            .transform((datos) => ({ salida: datos.salida }))
            .submit(salida(registroActual.value.id), opciones);

        return;
    }

    formulario
        .transform(({ entrada, salida: fin, notas }) => ({
            entrada,
            salida: fin,
            notas,
        }))
        .submit(update(registroActual.value.id), opciones);
}

const titulos: Record<Modo, string> = {
    alta: 'Registrar asistencia',
    salida: 'Registrar salida',
    correccion: 'Corregir registro',
};
</script>

<template>
    <Head title="Asistencia" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Asistencia"
            descripcion="Captura manual de entradas y salidas en hora local. No hay integración con relojes checadores."
        >
            <template v-if="puedeRegistrar" #acciones>
                <Button size="sm" @click="abrir('alta')">
                    <LogIn />
                    Registrar entrada
                </Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-6 px-4 py-4 md:px-6">
            <div class="flex flex-wrap items-end gap-2">
                <label class="flex flex-col gap-1 text-xs text-muted-foreground"
                    >Desde
                    <Input
                        type="date"
                        :model-value="filtros.desde"
                        class="h-8 w-40 md:text-compacto"
                        @change="
                            filtrar({
                                desde: ($event.target as HTMLInputElement)
                                    .value,
                            })
                        "
                    />
                </label>
                <label class="flex flex-col gap-1 text-xs text-muted-foreground"
                    >Hasta
                    <Input
                        type="date"
                        :model-value="filtros.hasta"
                        class="h-8 w-40 md:text-compacto"
                        @change="
                            filtrar({
                                hasta: ($event.target as HTMLInputElement)
                                    .value,
                            })
                        "
                    />
                </label>
                <SelectorFiltro
                    :model-value="filtros.empleado"
                    :opciones="opciones.empleados"
                    etiqueta="Filtrar por empleado"
                    texto-todos="Todos los empleados"
                    @update:model-value="(empleado) => filtrar({ empleado })"
                />
                <SelectorFiltro
                    :model-value="filtros.departamento"
                    :opciones="opciones.departamentos"
                    etiqueta="Filtrar por departamento"
                    texto-todos="Todos los departamentos"
                    @update:model-value="
                        (departamento) => filtrar({ departamento })
                    "
                />
            </div>

            <section
                v-if="abiertos.length > 0"
                class="rounded-md border bg-surface"
                aria-labelledby="titulo-abiertos"
            >
                <h2
                    id="titulo-abiertos"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Entradas sin salida ({{ abiertos.length }})
                </h2>
                <ul class="divide-y">
                    <li
                        v-for="registro in abiertos"
                        :key="registro.id"
                        class="flex flex-wrap items-center justify-between gap-2 px-4 py-2 text-compacto"
                    >
                        <span>
                            <span class="font-medium">{{
                                registro.empleado?.nombre
                            }}</span>
                            <span class="text-muted-foreground">
                                · entrada {{ registro.fecha }}
                                {{ registro.entrada }}</span
                            >
                        </span>
                        <Button
                            v-if="puedeRegistrar"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="h-7"
                            @click="abrir('salida', registro)"
                            >Registrar salida</Button
                        >
                    </li>
                </ul>
            </section>

            <div class="-mx-4 md:mx-0">
                <DataTable
                    :columnas="columnas"
                    :filas="registros.data"
                    etiqueta="Registros de asistencia"
                >
                    <template #celda-empleado="{ fila }">
                        <Link
                            v-if="fila.empleado"
                            :href="empleadoShow(fila.empleado.id)"
                            class="font-medium hover:underline"
                            >{{ fila.empleado.nombre }}</Link
                        >
                    </template>
                    <template #celda-salida="{ fila }">
                        <span v-if="fila.salida">{{ fila.salida }}</span>
                        <span v-else class="text-muted-foreground"
                            >Sin salida</span
                        >
                    </template>
                    <template #celda-minutos="{ fila }">
                        {{ formatearMinutos(fila.minutos) }}
                    </template>
                    <template #celda-origen_etiqueta="{ fila }">
                        <span>{{ fila.origen_etiqueta }}</span>
                        <span
                            v-if="fila.notas"
                            class="block text-xs text-muted-foreground"
                            >{{ fila.notas }}</span
                        >
                    </template>
                    <template #celda-acciones="{ fila }">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7"
                            @click="abrir('correccion', fila)"
                            >Corregir</Button
                        >
                    </template>
                    <template #vacio>
                        <EstadoVacio
                            :icono="Clock"
                            titulo="Sin registros en el periodo"
                            descripcion="Ajusta las fechas o registra una entrada."
                        />
                    </template>
                </DataTable>
                <Paginacion :paginador="registros" />
            </div>
        </div>

        <Dialog v-model:open="dialogo">
            <DialogContent class="gap-5 sm:max-w-md">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base">{{
                        titulos[modo]
                    }}</DialogTitle>
                    <DialogDescription class="text-compacto">
                        <template v-if="registroActual?.empleado">
                            {{ registroActual.empleado.nombre }} ·
                        </template>
                        Horas en la zona horaria comercial. No se admiten horas
                        futuras.
                    </DialogDescription>
                </DialogHeader>
                <form
                    id="formulario-asistencia"
                    class="grid gap-4"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-if="modo === 'alta'"
                        v-slot="{ id }"
                        etiqueta="Empleado"
                        :error="formulario.errors.empleado_id"
                        requerido
                    >
                        <select
                            :id="id"
                            v-model="formulario.empleado_id"
                            :class="claseSelect"
                        >
                            <option value="" disabled>Selecciona…</option>
                            <option
                                v-for="opcion in opciones.empleados"
                                :key="opcion.valor"
                                :value="opcion.valor"
                            >
                                {{ opcion.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-if="modo !== 'salida'"
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Entrada"
                        :error="formulario.errors.entrada"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.entrada"
                            type="datetime-local"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Salida"
                        :error="formulario.errors.salida"
                        :requerido="modo === 'salida'"
                        :opcional="modo !== 'salida'"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.salida"
                            type="datetime-local"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-if="modo !== 'salida'"
                        v-slot="{ id, invalido, describedBy }"
                        :etiqueta="
                            modo === 'correccion'
                                ? 'Motivo de la corrección'
                                : 'Notas'
                        "
                        :error="formulario.errors.notas"
                        :requerido="modo === 'correccion'"
                        :opcional="modo === 'alta'"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.notas"
                            maxlength="500"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                </form>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="formulario.processing"
                        @click="dialogo = false"
                        >Cancelar</Button
                    >
                    <Button
                        type="submit"
                        form="formulario-asistencia"
                        size="sm"
                        :disabled="formulario.processing"
                    >
                        <Spinner v-if="formulario.processing" />
                        Guardar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
