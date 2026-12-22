<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Building2, CalendarClock, Plus, Tags, UserCog } from '@lucide/vue';
import { computed, ref } from 'vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { NOMBRES_DIAS, claseSelect } from '@/components/personal/formato';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { index } from '@/routes/admin/personal/catalogos';
import * as rutasDepartamentos from '@/routes/admin/personal/catalogos/departamentos';
import * as rutasHorarios from '@/routes/admin/personal/catalogos/horarios';
import * as rutasPuestos from '@/routes/admin/personal/catalogos/puestos';
import * as rutasTipos from '@/routes/admin/personal/catalogos/tipos-incidencia';
import type { ColumnaTabla } from '@/types';
import type {
    DepartamentoCatalogo,
    DiaHorario,
    HorarioCatalogo,
    PuestoCatalogo,
    TipoIncidenciaCatalogo,
} from '@/types/personal';

const props = defineProps<{
    departamentos: DepartamentoCatalogo[];
    puestos: PuestoCatalogo[];
    horarios: HorarioCatalogo[];
    tiposIncidencia: TipoIncidenciaCatalogo[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Catálogos de personal', href: index() }],
    },
});

type Catalogo = 'departamento' | 'puesto' | 'horario' | 'tipo';

const titulos: Record<Catalogo, string> = {
    departamento: 'departamento',
    puesto: 'puesto',
    horario: 'horario',
    tipo: 'tipo de incidencia',
};

const columnasBase: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Nombre' },
    { clave: 'uso', titulo: 'En uso', alineacion: 'derecha' },
    { clave: 'activo', titulo: 'Estado' },
    { clave: 'acciones', titulo: '', alineacion: 'derecha', ancho: '1%' },
];
const columnasPuestos: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Puesto' },
    { clave: 'departamento', titulo: 'Departamento' },
    ...columnasBase.slice(1),
];
const columnasHorarios: ColumnaTabla[] = [
    { clave: 'nombre', titulo: 'Horario' },
    { clave: 'resumen', titulo: 'Días y horas', ocultarEnMovil: true },
    ...columnasBase.slice(1),
];

const opcionesDepartamento = computed(() =>
    props.departamentos.map((d) => ({
        valor: String(d.id),
        etiqueta: d.activo ? d.nombre : `${d.nombre} (inactivo)`,
    })),
);

/* Formulario único */
const catalogo = ref<Catalogo>('departamento');
const editandoId = ref<number | null>(null);
const dialogo = ref(false);

const formulario = useForm({
    nombre: '',
    descripcion: '',
    activo: true,
    departamento_id: '',
    minutos_tolerancia: '0',
    dias: [] as DiaHorario[],
});

type Registro = {
    id: number;
    nombre: string;
    descripcion: string | null;
    activo: boolean;
    departamento_id?: number | null;
    minutos_tolerancia?: number;
    dias?: DiaHorario[];
};

function abrir(tipo: Catalogo, registro: Registro | null): void {
    catalogo.value = tipo;
    editandoId.value = registro?.id ?? null;
    formulario.defaults({
        nombre: registro?.nombre ?? '',
        descripcion: registro?.descripcion ?? '',
        activo: registro?.activo ?? true,
        departamento_id:
            registro?.departamento_id === null ||
            registro?.departamento_id === undefined
                ? ''
                : String(registro.departamento_id),
        minutos_tolerancia: String(registro?.minutos_tolerancia ?? 0),
        dias: registro?.dias
            ? registro.dias.map((d) => ({ ...d }))
            : [1, 2, 3, 4, 5].map((dia) => ({
                  dia,
                  entrada: '09:00',
                  salida: '18:00',
              })),
    });
    formulario.reset();
    formulario.clearErrors();
    dialogo.value = true;
}

function diaActivo(dia: number): boolean {
    return formulario.dias.some((d) => d.dia === dia);
}

function alternarDia(dia: number, activo: boolean): void {
    if (activo && !diaActivo(dia)) {
        formulario.dias = [
            ...formulario.dias,
            { dia, entrada: '09:00', salida: '18:00' },
        ].sort((a, b) => a.dia - b.dia);
    } else if (!activo) {
        formulario.dias = formulario.dias.filter((d) => d.dia !== dia);
    }
}

function errorDia(
    dia: number,
    campo: 'entrada' | 'salida',
): string | undefined {
    const indice = formulario.dias.findIndex((d) => d.dia === dia);
    const errores = formulario.errors as Record<string, string | undefined>;

    return errores[`dias.${indice}.${campo}`];
}

function guardar(): void {
    const rutas = {
        departamento: rutasDepartamentos,
        puesto: rutasPuestos,
        horario: rutasHorarios,
        tipo: rutasTipos,
    }[catalogo.value];

    const destino =
        editandoId.value === null
            ? rutas.store()
            : rutas.update(editandoId.value);

    formulario
        .transform(
            ({
                nombre,
                descripcion,
                activo,
                departamento_id,
                minutos_tolerancia,
                dias,
            }) => {
                const base = { nombre, descripcion, activo };

                if (catalogo.value === 'puesto') {
                    return { ...base, departamento_id };
                }

                if (catalogo.value === 'horario') {
                    return { ...base, minutos_tolerancia, dias };
                }

                return base;
            },
        )
        .submit(destino, {
            preserveScroll: true,
            onSuccess: () => {
                dialogo.value = false;
            },
        });
}
</script>

<template>
    <Head title="Catálogos de personal" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            titulo="Catálogos de personal"
            descripcion="Departamentos, puestos, horarios y tipos de incidencia. No se eliminan: desactívalos para que dejen de ofrecerse."
        />

        <div class="px-4 py-6 md:px-6">
            <Tabs default-value="departamentos" class="gap-4">
                <TabsList class="flex-wrap">
                    <TabsTrigger value="departamentos"
                        >Departamentos</TabsTrigger
                    >
                    <TabsTrigger value="puestos">Puestos</TabsTrigger>
                    <TabsTrigger value="horarios">Horarios</TabsTrigger>
                    <TabsTrigger value="tipos">Tipos de incidencia</TabsTrigger>
                </TabsList>

                <TabsContent value="departamentos" class="flex flex-col gap-3">
                    <div class="flex justify-end">
                        <Button size="sm" @click="abrir('departamento', null)">
                            <Plus />
                            Nuevo departamento
                        </Button>
                    </div>
                    <DataTable
                        :columnas="columnasBase"
                        :filas="departamentos"
                        etiqueta="Departamentos"
                    >
                        <template #celda-nombre="{ fila }">
                            <span class="font-medium">{{ fila.nombre }}</span>
                            <span
                                v-if="fila.descripcion"
                                class="block text-xs text-muted-foreground"
                                >{{ fila.descripcion }}</span
                            >
                        </template>
                        <template #celda-uso="{ fila }">
                            {{ fila.empleados }} empleados ·
                            {{ fila.puestos }} puestos
                        </template>
                        <template #celda-activo="{ fila }">
                            <IndicadorEstado
                                :etiqueta="fila.activo ? 'Activo' : 'Inactivo'"
                                :tono="fila.activo ? 'exito' : 'neutro'"
                            />
                        </template>
                        <template #celda-acciones="{ fila }">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7"
                                @click="abrir('departamento', fila)"
                                >Editar</Button
                            >
                        </template>
                        <template #vacio>
                            <EstadoVacio
                                :icono="Building2"
                                titulo="Aún no hay departamentos"
                            />
                        </template>
                    </DataTable>
                </TabsContent>

                <TabsContent value="puestos" class="flex flex-col gap-3">
                    <div class="flex justify-end">
                        <Button size="sm" @click="abrir('puesto', null)">
                            <Plus />
                            Nuevo puesto
                        </Button>
                    </div>
                    <DataTable
                        :columnas="columnasPuestos"
                        :filas="puestos"
                        etiqueta="Puestos"
                    >
                        <template #celda-nombre="{ fila }">
                            <span class="font-medium">{{ fila.nombre }}</span>
                            <span
                                v-if="fila.descripcion"
                                class="block text-xs text-muted-foreground"
                                >{{ fila.descripcion }}</span
                            >
                        </template>
                        <template #celda-departamento="{ fila }">
                            {{ fila.departamento ?? 'General' }}
                        </template>
                        <template #celda-uso="{ fila }">
                            {{ fila.empleados }} empleados
                        </template>
                        <template #celda-activo="{ fila }">
                            <IndicadorEstado
                                :etiqueta="fila.activo ? 'Activo' : 'Inactivo'"
                                :tono="fila.activo ? 'exito' : 'neutro'"
                            />
                        </template>
                        <template #celda-acciones="{ fila }">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7"
                                @click="abrir('puesto', fila)"
                                >Editar</Button
                            >
                        </template>
                        <template #vacio>
                            <EstadoVacio
                                :icono="UserCog"
                                titulo="Aún no hay puestos"
                            />
                        </template>
                    </DataTable>
                </TabsContent>

                <TabsContent value="horarios" class="flex flex-col gap-3">
                    <div class="flex justify-end">
                        <Button size="sm" @click="abrir('horario', null)">
                            <Plus />
                            Nuevo horario
                        </Button>
                    </div>
                    <DataTable
                        :columnas="columnasHorarios"
                        :filas="horarios"
                        etiqueta="Horarios de trabajo"
                    >
                        <template #celda-nombre="{ fila }">
                            <span class="font-medium">{{ fila.nombre }}</span>
                            <span
                                v-if="fila.minutos_tolerancia > 0"
                                class="block text-xs text-muted-foreground"
                                >Tolerancia
                                {{ fila.minutos_tolerancia }} min</span
                            >
                        </template>
                        <template #celda-uso="{ fila }">
                            {{ fila.empleados }} empleados
                        </template>
                        <template #celda-activo="{ fila }">
                            <IndicadorEstado
                                :etiqueta="fila.activo ? 'Activo' : 'Inactivo'"
                                :tono="fila.activo ? 'exito' : 'neutro'"
                            />
                        </template>
                        <template #celda-acciones="{ fila }">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7"
                                @click="abrir('horario', fila)"
                                >Editar</Button
                            >
                        </template>
                        <template #vacio>
                            <EstadoVacio
                                :icono="CalendarClock"
                                titulo="Aún no hay horarios"
                            />
                        </template>
                    </DataTable>
                </TabsContent>

                <TabsContent value="tipos" class="flex flex-col gap-3">
                    <div class="flex justify-end">
                        <Button size="sm" @click="abrir('tipo', null)">
                            <Plus />
                            Nuevo tipo de incidencia
                        </Button>
                    </div>
                    <DataTable
                        :columnas="columnasBase"
                        :filas="tiposIncidencia"
                        etiqueta="Tipos de incidencia"
                    >
                        <template #celda-nombre="{ fila }">
                            <span class="font-medium">{{ fila.nombre }}</span>
                            <span
                                v-if="fila.descripcion"
                                class="block text-xs text-muted-foreground"
                                >{{ fila.descripcion }}</span
                            >
                        </template>
                        <template #celda-uso="{ fila }">
                            {{ fila.incidencias }} incidencias
                        </template>
                        <template #celda-activo="{ fila }">
                            <IndicadorEstado
                                :etiqueta="fila.activo ? 'Activo' : 'Inactivo'"
                                :tono="fila.activo ? 'exito' : 'neutro'"
                            />
                        </template>
                        <template #celda-acciones="{ fila }">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7"
                                @click="abrir('tipo', fila)"
                                >Editar</Button
                            >
                        </template>
                        <template #vacio>
                            <EstadoVacio
                                :icono="Tags"
                                titulo="Aún no hay tipos de incidencia"
                            />
                        </template>
                    </DataTable>
                </TabsContent>
            </Tabs>
        </div>

        <Dialog v-model:open="dialogo">
            <DialogContent class="gap-5 sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle class="text-base"
                        >{{ editandoId === null ? 'Nuevo' : 'Editar' }}
                        {{ titulos[catalogo] }}</DialogTitle
                    >
                </DialogHeader>
                <form
                    id="formulario-catalogo"
                    class="grid gap-4"
                    novalidate
                    @submit.prevent="guardar"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre"
                        :error="formulario.errors.nombre"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.nombre"
                            maxlength="120"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-if="catalogo === 'puesto'"
                        v-slot="{ id }"
                        etiqueta="Departamento"
                        :error="formulario.errors.departamento_id"
                        opcional
                    >
                        <select
                            :id="id"
                            v-model="formulario.departamento_id"
                            :class="claseSelect"
                        >
                            <option value="">General (sin departamento)</option>
                            <option
                                v-for="opcion in opcionesDepartamento"
                                :key="opcion.valor"
                                :value="opcion.valor"
                            >
                                {{ opcion.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Descripción"
                        :error="formulario.errors.descripcion"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.descripcion"
                            maxlength="500"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <template v-if="catalogo === 'horario'">
                        <CampoFormulario
                            v-slot="{ id, invalido, describedBy }"
                            etiqueta="Minutos de tolerancia"
                            :error="formulario.errors.minutos_tolerancia"
                            requerido
                        >
                            <Input
                                :id="id"
                                v-model="formulario.minutos_tolerancia"
                                inputmode="numeric"
                                :aria-invalid="invalido || undefined"
                                :aria-describedby="describedBy"
                                class="h-8 w-28 text-right tabular-nums md:text-compacto"
                            />
                        </CampoFormulario>
                        <fieldset class="flex flex-col gap-1.5">
                            <legend class="mb-1 text-compacto font-medium">
                                Días laborables
                            </legend>
                            <p
                                v-if="formulario.errors.dias"
                                class="text-xs text-danger-foreground"
                            >
                                {{ formulario.errors.dias }}
                            </p>
                            <div
                                v-for="(nombreDia, dia) in NOMBRES_DIAS"
                                :key="dia"
                                class="grid grid-cols-[7rem_1fr_1fr] items-center gap-2 text-compacto"
                            >
                                <label class="flex items-center gap-2">
                                    <Checkbox
                                        :model-value="diaActivo(Number(dia))"
                                        @update:model-value="
                                            (valor) =>
                                                alternarDia(
                                                    Number(dia),
                                                    valor === true,
                                                )
                                        "
                                    />
                                    {{ nombreDia }}
                                </label>
                                <template
                                    v-for="registro in formulario.dias.filter(
                                        (d) => d.dia === Number(dia),
                                    )"
                                    :key="registro.dia"
                                >
                                    <div>
                                        <Input
                                            v-model="registro.entrada"
                                            type="time"
                                            :aria-label="`Entrada ${nombreDia}`"
                                            class="h-8 md:text-compacto"
                                        />
                                        <span
                                            v-if="
                                                errorDia(
                                                    registro.dia,
                                                    'entrada',
                                                )
                                            "
                                            class="text-xs text-danger-foreground"
                                            >{{
                                                errorDia(
                                                    registro.dia,
                                                    'entrada',
                                                )
                                            }}</span
                                        >
                                    </div>
                                    <div>
                                        <Input
                                            v-model="registro.salida"
                                            type="time"
                                            :aria-label="`Salida ${nombreDia}`"
                                            class="h-8 md:text-compacto"
                                        />
                                        <span
                                            v-if="
                                                errorDia(registro.dia, 'salida')
                                            "
                                            class="text-xs text-danger-foreground"
                                            >{{
                                                errorDia(registro.dia, 'salida')
                                            }}</span
                                        >
                                    </div>
                                </template>
                            </div>
                        </fieldset>
                    </template>
                    <label
                        class="flex items-center justify-between gap-3 text-compacto"
                    >
                        <span>
                            Activo
                            <span class="block text-xs text-muted-foreground"
                                >Si lo desactivas deja de ofrecerse; los
                                registros existentes lo conservan.</span
                            >
                        </span>
                        <Switch v-model="formulario.activo" />
                    </label>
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
                        form="formulario-catalogo"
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
