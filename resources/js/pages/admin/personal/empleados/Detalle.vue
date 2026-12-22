<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Clock, Eye, History, Pencil, Plus, UserX } from '@lucide/vue';
import { ref } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import DataTable from '@/components/admin/DataTable.vue';
import EstadoVacio from '@/components/admin/EstadoVacio.vue';
import IndicadorEstado from '@/components/admin/IndicadorEstado.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import DialogoSolicitudAusencia from '@/components/personal/DialogoSolicitudAusencia.vue';
import {
    NOMBRES_DIAS,
    fechaLegible,
    formatearMinutos,
    tonoEstadoEmpleado,
} from '@/components/personal/formato';
import SeccionActividades from '@/components/personal/SeccionActividades.vue';
import SeccionCompensaciones from '@/components/personal/SeccionCompensaciones.vue';
import SeccionContratos from '@/components/personal/SeccionContratos.vue';
import SeccionDocumentos from '@/components/personal/SeccionDocumentos.vue';
import SeccionIncidencias from '@/components/personal/SeccionIncidencias.vue';
import TablaAusencias from '@/components/personal/TablaAusencias.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { show as auditoriaShow } from '@/routes/admin/auditoria';
import { index as asistenciaIndex } from '@/routes/admin/personal/asistencia';
import {
    baja,
    edit,
    index,
    reactivar,
    show,
} from '@/routes/admin/personal/empleados';
import { show as usuarioShow } from '@/routes/admin/usuarios';
import type { BreadcrumbItem, ColumnaTabla } from '@/types';
import type {
    ActividadEmpleado,
    CompensacionEmpleado,
    ContratoEmpleado,
    DatosSensiblesEmpleado,
    DocumentoEmpleado,
    EmpleadoDatos,
    IncidenciaEmpleado,
    OpcionesFichaEmpleado,
    PermisosFichaEmpleado,
    RegistroAsistencia,
    RegistroAuditoriaEmpleado,
    SolicitudAusencia,
} from '@/types/personal';

const props = defineProps<{
    empleado: EmpleadoDatos;
    /** Prop opcional: solo llega al pedirla (y la consulta se audita). */
    datosSensibles?: DatosSensiblesEmpleado | null;
    contratos: ContratoEmpleado[];
    documentos: DocumentoEmpleado[] | null;
    asistencia: RegistroAsistencia[] | null;
    ausencias: SolicitudAusencia[] | null;
    incidencias: IncidenciaEmpleado[] | null;
    actividades: ActividadEmpleado[];
    compensaciones: CompensacionEmpleado[] | null;
    auditoria: RegistroAuditoriaEmpleado[] | null;
    opciones: OpcionesFichaEmpleado;
    permisos: PermisosFichaEmpleado;
}>();

defineOptions({
    layout: (paginaProps: { empleado: { id: number; nombre: string } }) => ({
        breadcrumbs: [
            { title: 'Empleados', href: index() },
            {
                title: paginaProps.empleado.nombre,
                href: show(paginaProps.empleado.id),
            },
        ] satisfies BreadcrumbItem[],
    }),
});

/* Datos personales bajo demanda */
const cargandoSensibles = ref(false);

function mostrarDatosSensibles(): void {
    router.reload({
        only: ['datosSensibles'],
        onStart: () => {
            cargandoSensibles.value = true;
        },
        onFinish: () => {
            cargandoSensibles.value = false;
        },
    });
}

const etiquetasSensibles: Record<keyof DatosSensiblesEmpleado, string> = {
    curp: 'CURP',
    rfc: 'RFC',
    nss: 'NSS',
    fecha_nacimiento: 'Fecha de nacimiento',
    domicilio: 'Domicilio',
    contacto_emergencia_nombre: 'Contacto de emergencia',
    contacto_emergencia_telefono: 'Teléfono del contacto',
    contacto_emergencia_parentesco: 'Parentesco',
};

/* Baja y reactivación */
const dialogoBaja = ref(false);
const formularioBaja = useForm({
    fecha_baja: '',
    motivo_baja: '',
    desactivar_usuario: false,
});

function abrirBaja(): void {
    formularioBaja.reset();
    formularioBaja.clearErrors();
    dialogoBaja.value = true;
}

function darBaja(): void {
    formularioBaja.submit(baja(props.empleado.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoBaja.value = false;
        },
    });
}

const formularioReactivar = useForm({ motivo: '' });
const dialogoReactivar = ref(false);

function reactivarEmpleado(): void {
    formularioReactivar.submit(reactivar(props.empleado.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogoReactivar.value = false;
        },
    });
}

const dialogoAusencia = ref(false);

const columnasAsistencia: ColumnaTabla[] = [
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'entrada', titulo: 'Entrada' },
    { clave: 'salida', titulo: 'Salida' },
    { clave: 'minutos', titulo: 'Tiempo', alineacion: 'derecha' },
    { clave: 'origen_etiqueta', titulo: 'Origen', ocultarEnMovil: true },
];

const columnasAuditoria: ColumnaTabla[] = [
    { clave: 'fecha', titulo: 'Fecha' },
    { clave: 'usuario', titulo: 'Usuario' },
    { clave: 'accion', titulo: 'Acción' },
    { clave: 'descripcion', titulo: 'Detalle', ocultarEnMovil: true },
];

const claseSeccion = 'rounded-md border bg-surface';
const claseTitulo = 'border-b px-4 py-2.5 text-compacto font-medium';
</script>

<template>
    <Head :title="empleado.nombre" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="empleado.nombre"
            :descripcion="
                [empleado.puesto, empleado.departamento]
                    .filter(Boolean)
                    .join(' · ') || undefined
            "
        >
            <template #default>
                <div class="flex flex-wrap items-center gap-3">
                    <span class="font-mono text-xs text-muted-foreground">{{
                        empleado.numero_empleado
                    }}</span>
                    <IndicadorEstado
                        :etiqueta="empleado.estado_etiqueta"
                        :tono="tonoEstadoEmpleado(empleado.estado)"
                    />
                </div>
            </template>
            <template #acciones>
                <Button
                    v-if="permisos.reactivar"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="dialogoReactivar = true"
                    >Reactivar</Button
                >
                <Button
                    v-if="permisos.darBaja"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="abrirBaja"
                >
                    <UserX />
                    Dar de baja
                </Button>
                <Button v-if="permisos.editar" as-child size="sm">
                    <Link :href="edit(empleado.id)">
                        <Pencil />
                        Editar
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <div class="px-4 py-6 md:px-6">
            <Aviso
                v-if="empleado.estado === 'baja'"
                tono="advertencia"
                class="mb-4"
            >
                Baja el {{ fechaLegible(empleado.fecha_baja) }}.
                {{ empleado.motivo_baja }}
            </Aviso>

            <Tabs default-value="general" class="gap-4">
                <TabsList class="flex-wrap">
                    <TabsTrigger value="general">Datos generales</TabsTrigger>
                    <TabsTrigger value="expediente"
                        >Expediente y contratos</TabsTrigger
                    >
                    <TabsTrigger
                        v-if="permisos.verAsistencia"
                        value="asistencia"
                        >Asistencia</TabsTrigger
                    >
                    <TabsTrigger v-if="permisos.verAusencias" value="ausencias"
                        >Ausencias</TabsTrigger
                    >
                    <TabsTrigger
                        v-if="permisos.gestionarIncidencias"
                        value="incidencias"
                        >Incidencias</TabsTrigger
                    >
                    <TabsTrigger value="actividades">Actividades</TabsTrigger>
                    <TabsTrigger
                        v-if="permisos.verCompensaciones"
                        value="compensaciones"
                        >Sueldo</TabsTrigger
                    >
                    <TabsTrigger v-if="permisos.verAuditoria" value="historial"
                        >Historial</TabsTrigger
                    >
                </TabsList>

                <TabsContent value="general" class="flex flex-col gap-6">
                    <section :class="claseSeccion" aria-labelledby="s-lab">
                        <h2 id="s-lab" :class="claseTitulo">Datos laborales</h2>
                        <dl
                            class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-2 lg:grid-cols-4"
                        >
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Correo laboral
                                </dt>
                                <dd class="break-all">
                                    {{ empleado.correo_laboral ?? '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Teléfono laboral
                                </dt>
                                <dd>{{ empleado.telefono_laboral ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Fecha de ingreso
                                </dt>
                                <dd>
                                    {{ fechaLegible(empleado.fecha_ingreso) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Responsable
                                </dt>
                                <dd>
                                    <Link
                                        v-if="empleado.jefe"
                                        :href="show(empleado.jefe.id)"
                                        class="hover:underline"
                                        >{{ empleado.jefe.nombre }}</Link
                                    >
                                    <span v-else>—</span>
                                </dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-xs text-muted-foreground">
                                    Cuenta del ERP
                                </dt>
                                <dd>
                                    <template v-if="empleado.usuario">
                                        <Link
                                            :href="
                                                usuarioShow(empleado.usuario.id)
                                            "
                                            class="hover:underline"
                                            >{{ empleado.usuario.nombre }}</Link
                                        >
                                        <span class="text-muted-foreground">
                                            · {{ empleado.usuario.correo }}
                                            {{
                                                empleado.usuario.activo
                                                    ? ''
                                                    : '· desactivada'
                                            }}</span
                                        >
                                    </template>
                                    <span v-else class="text-muted-foreground"
                                        >Sin cuenta ligada</span
                                    >
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section :class="claseSeccion" aria-labelledby="s-hor">
                        <h2 id="s-hor" :class="claseTitulo">Horario</h2>
                        <div class="p-4 text-compacto">
                            <template v-if="empleado.horario">
                                <p class="mb-2 font-medium">
                                    {{ empleado.horario.nombre }}
                                    <span
                                        v-if="
                                            empleado.horario
                                                .minutos_tolerancia > 0
                                        "
                                        class="font-normal text-muted-foreground"
                                        >· tolerancia de
                                        {{
                                            empleado.horario.minutos_tolerancia
                                        }}
                                        min</span
                                    >
                                </p>
                                <ul
                                    class="grid gap-1 sm:grid-cols-2 lg:grid-cols-4"
                                >
                                    <li
                                        v-for="dia in empleado.horario.dias"
                                        :key="dia.dia"
                                        class="flex justify-between gap-2 border-b py-1 last:border-0"
                                    >
                                        <span>{{ NOMBRES_DIAS[dia.dia] }}</span>
                                        <span data-numerico
                                            >{{ dia.entrada }}–{{
                                                dia.salida
                                            }}</span
                                        >
                                    </li>
                                </ul>
                            </template>
                            <p v-else class="text-muted-foreground">
                                Sin horario asignado.
                            </p>
                        </div>
                    </section>

                    <section
                        v-if="permisos.verDatosSensibles"
                        :class="claseSeccion"
                        aria-labelledby="s-per"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
                        >
                            <h2 id="s-per" class="text-compacto font-medium">
                                Datos personales
                            </h2>
                            <Button
                                v-if="!datosSensibles"
                                type="button"
                                variant="outline"
                                size="sm"
                                class="h-7"
                                :disabled="cargandoSensibles"
                                @click="mostrarDatosSensibles"
                            >
                                <Spinner v-if="cargandoSensibles" />
                                <Eye v-else />
                                Mostrar
                            </Button>
                        </div>
                        <dl
                            v-if="datosSensibles"
                            class="grid gap-x-6 gap-y-3 p-4 text-compacto sm:grid-cols-2 lg:grid-cols-4"
                        >
                            <div
                                v-for="(etiqueta, campo) in etiquetasSensibles"
                                :key="campo"
                                :class="
                                    campo === 'domicilio' ? 'sm:col-span-2' : ''
                                "
                            >
                                <dt class="text-xs text-muted-foreground">
                                    {{ etiqueta }}
                                </dt>
                                <dd
                                    :class="
                                        ['curp', 'rfc', 'nss'].includes(campo)
                                            ? 'font-mono'
                                            : 'whitespace-pre-line'
                                    "
                                >
                                    {{
                                        campo === 'fecha_nacimiento'
                                            ? fechaLegible(
                                                  datosSensibles[campo],
                                              )
                                            : (datosSensibles[campo] ?? '—')
                                    }}
                                </dd>
                            </div>
                        </dl>
                        <p
                            v-else
                            class="p-4 text-compacto text-muted-foreground"
                        >
                            Información cifrada. Al mostrarla, la consulta queda
                            registrada en la bitácora.
                        </p>
                    </section>
                </TabsContent>

                <TabsContent value="expediente" class="flex flex-col gap-6">
                    <SeccionDocumentos
                        v-if="documentos"
                        :empleado-id="empleado.id"
                        :documentos="documentos"
                        :puede-gestionar="permisos.gestionarDocumentos"
                        :tipos-documento="opciones.tiposDocumento"
                        :extensiones="opciones.extensionesArchivo"
                    />
                    <Aviso v-else tono="info">
                        El expediente requiere permiso para consultar documentos
                        de personal.
                    </Aviso>
                    <SeccionContratos
                        :empleado-id="empleado.id"
                        :contratos="contratos"
                        :puede-gestionar="permisos.gestionarContratos"
                        :puede-ver-archivos="permisos.verDocumentos"
                        :puede-adjuntar="permisos.gestionarDocumentos"
                        :tipos-contrato="opciones.tiposContrato"
                        :extensiones="opciones.extensionesArchivo"
                    />
                </TabsContent>

                <TabsContent v-if="asistencia" value="asistencia">
                    <section :class="claseSeccion" aria-labelledby="s-asi">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
                        >
                            <h2 id="s-asi" class="text-compacto font-medium">
                                Últimos registros de asistencia
                            </h2>
                            <Button
                                as-child
                                variant="outline"
                                size="sm"
                                class="h-7"
                            >
                                <Link
                                    :href="
                                        asistenciaIndex({
                                            query: { empleado: empleado.id },
                                        })
                                    "
                                    >Ver todo</Link
                                >
                            </Button>
                        </div>
                        <DataTable
                            :columnas="columnasAsistencia"
                            :filas="asistencia"
                            etiqueta="Asistencia del empleado"
                        >
                            <template #celda-salida="{ fila }">
                                <span v-if="fila.salida">{{
                                    fila.salida
                                }}</span>
                                <span v-else class="text-muted-foreground"
                                    >Sin salida</span
                                >
                            </template>
                            <template #celda-minutos="{ fila }">
                                {{ formatearMinutos(fila.minutos) }}
                            </template>
                            <template #vacio>
                                <EstadoVacio
                                    :icono="Clock"
                                    titulo="Sin registros de asistencia"
                                />
                            </template>
                        </DataTable>
                    </section>
                </TabsContent>

                <TabsContent v-if="ausencias" value="ausencias">
                    <section :class="claseSeccion" aria-labelledby="s-aus">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2.5"
                        >
                            <h2 id="s-aus" class="text-compacto font-medium">
                                Vacaciones, permisos y ausencias
                            </h2>
                            <Button
                                v-if="
                                    permisos.solicitarAusencia &&
                                    empleado.estado === 'activo'
                                "
                                type="button"
                                variant="outline"
                                size="sm"
                                class="h-7"
                                @click="dialogoAusencia = true"
                            >
                                <Plus />
                                Registrar solicitud
                            </Button>
                        </div>
                        <TablaAusencias :solicitudes="ausencias" />
                    </section>
                    <DialogoSolicitudAusencia
                        v-model:open="dialogoAusencia"
                        :tipos="opciones.tiposAusencia"
                        :empleado-id="empleado.id"
                    />
                </TabsContent>

                <TabsContent v-if="incidencias" value="incidencias">
                    <SeccionIncidencias
                        :empleado-id="empleado.id"
                        :incidencias="incidencias"
                        :tipos-incidencia="opciones.tiposIncidencia"
                    />
                </TabsContent>

                <TabsContent value="actividades">
                    <SeccionActividades
                        :empleado-id="empleado.id"
                        :actividades="actividades"
                        :puede-gestionar="permisos.gestionarActividades"
                        :estados="opciones.estadosActividad"
                    />
                </TabsContent>

                <TabsContent v-if="compensaciones" value="compensaciones">
                    <SeccionCompensaciones
                        :empleado-id="empleado.id"
                        :compensaciones="compensaciones"
                        :puede-gestionar="permisos.gestionarCompensaciones"
                        :periodicidades="opciones.periodicidades"
                    />
                </TabsContent>

                <TabsContent v-if="auditoria" value="historial">
                    <section :class="claseSeccion" aria-labelledby="s-his">
                        <h2 id="s-his" :class="claseTitulo">
                            Historial de auditoría del empleado
                        </h2>
                        <DataTable
                            :columnas="columnasAuditoria"
                            :filas="auditoria"
                            etiqueta="Historial de auditoría"
                        >
                            <template #celda-accion="{ fila }">
                                <Link
                                    :href="auditoriaShow(fila.id)"
                                    class="font-mono text-xs hover:underline"
                                    >{{ fila.accion }}</Link
                                >
                            </template>
                            <template #celda-descripcion="{ fila }">
                                <span class="block">{{
                                    fila.descripcion
                                }}</span>
                                <span
                                    v-if="fila.motivo"
                                    class="block text-xs text-muted-foreground"
                                    >{{ fila.motivo }}</span
                                >
                            </template>
                            <template #vacio>
                                <EstadoVacio
                                    :icono="History"
                                    titulo="Sin eventos registrados"
                                />
                            </template>
                        </DataTable>
                    </section>
                </TabsContent>
            </Tabs>
        </div>

        <Dialog v-model:open="dialogoBaja">
            <DialogContent class="gap-5 sm:max-w-md">
                <DialogHeader class="gap-1.5">
                    <DialogTitle class="text-base"
                        >Dar de baja a {{ empleado.nombre }}</DialogTitle
                    >
                    <DialogDescription class="text-compacto">
                        El expediente, la asistencia y el historial se
                        conservan. Se cierra la vigencia del sueldo registrado.
                    </DialogDescription>
                </DialogHeader>
                <form
                    id="formulario-baja"
                    class="grid gap-4"
                    novalidate
                    @submit.prevent="darBaja"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Fecha de baja"
                        :error="formularioBaja.errors.fecha_baja"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formularioBaja.fecha_baja"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="h-8 md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Motivo"
                        :error="formularioBaja.errors.motivo_baja"
                        requerido
                    >
                        <Textarea
                            :id="id"
                            v-model="formularioBaja.motivo_baja"
                            rows="2"
                            maxlength="500"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <template v-if="empleado.usuario">
                        <label
                            v-if="permisos.desactivarUsuario"
                            class="flex items-start gap-2 text-compacto"
                        >
                            <Checkbox
                                v-model="formularioBaja.desactivar_usuario"
                                class="mt-0.5"
                            />
                            <span>
                                Desactivar también su cuenta del ERP ({{
                                    empleado.usuario.correo
                                }})
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >La cuenta no se elimina; se cierran sus
                                    sesiones.</span
                                >
                            </span>
                        </label>
                        <Aviso v-else tono="advertencia">
                            El empleado tiene una cuenta del ERP. La baja no la
                            desactiva; pide a un administrador de usuarios que
                            lo haga.
                        </Aviso>
                        <p
                            v-if="formularioBaja.errors.desactivar_usuario"
                            class="text-xs text-danger-foreground"
                        >
                            {{ formularioBaja.errors.desactivar_usuario }}
                        </p>
                    </template>
                </form>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="formularioBaja.processing"
                        @click="dialogoBaja = false"
                        >Cancelar</Button
                    >
                    <Button
                        type="submit"
                        form="formulario-baja"
                        variant="destructive"
                        size="sm"
                        :disabled="formularioBaja.processing"
                    >
                        <Spinner v-if="formularioBaja.processing" />
                        Dar de baja
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="dialogoReactivar">
            <DialogContent class="gap-5 sm:max-w-md">
                <DialogHeader>
                    <DialogTitle class="text-base"
                        >Reactivar a {{ empleado.nombre }}</DialogTitle
                    >
                </DialogHeader>
                <form
                    id="formulario-reactivar"
                    novalidate
                    @submit.prevent="reactivarEmpleado"
                >
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Motivo"
                        :error="formularioReactivar.errors.motivo"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formularioReactivar.motivo"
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
                        @click="dialogoReactivar = false"
                        >Cancelar</Button
                    >
                    <Button
                        type="submit"
                        form="formulario-reactivar"
                        size="sm"
                        :disabled="formularioReactivar.processing"
                    >
                        <Spinner v-if="formularioReactivar.processing" />
                        Reactivar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
