<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Aviso from '@/components/admin/Aviso.vue';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { claseSelect } from '@/components/personal/formato';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    create,
    edit,
    index,
    show,
    store,
    update,
} from '@/routes/admin/personal/empleados';
import type { BreadcrumbItem, OpcionSelector } from '@/types';
import type { DatosSensiblesEmpleado, EmpleadoDatos } from '@/types/personal';

type OpcionPuesto = OpcionSelector & { departamento_id: number | null };

const props = defineProps<{
    empleado: EmpleadoDatos | null;
    datosSensibles: DatosSensiblesEmpleado | null;
    opciones: {
        departamentos: OpcionSelector[];
        puestos: OpcionPuesto[];
        horarios: OpcionSelector[];
        jefes: OpcionSelector[];
        usuarios: OpcionSelector[];
    };
    puedeCapturarDatosSensibles: boolean;
}>();

defineOptions({
    layout: (paginaProps: {
        empleado: { id: number; nombre: string } | null;
    }) => ({
        breadcrumbs: (paginaProps.empleado
            ? [
                  { title: 'Empleados', href: index() },
                  {
                      title: paginaProps.empleado.nombre,
                      href: show(paginaProps.empleado.id),
                  },
                  { title: 'Editar', href: edit(paginaProps.empleado.id) },
              ]
            : [
                  { title: 'Empleados', href: index() },
                  { title: 'Nuevo empleado', href: create() },
              ]) satisfies BreadcrumbItem[],
    }),
});

const texto = (valor: number | string | null | undefined): string =>
    valor === null || valor === undefined ? '' : String(valor);

const formulario = useForm({
    numero_empleado: props.empleado?.numero_empleado ?? '',
    nombres: props.empleado?.nombres ?? '',
    apellidos: props.empleado?.apellidos ?? '',
    correo_laboral: props.empleado?.correo_laboral ?? '',
    telefono_laboral: props.empleado?.telefono_laboral ?? '',
    usuario_id: texto(props.empleado?.usuario_id),
    departamento_id: texto(props.empleado?.departamento_id),
    puesto_id: texto(props.empleado?.puesto_id),
    jefe_id: texto(props.empleado?.jefe_id),
    horario_trabajo_id: texto(props.empleado?.horario_trabajo_id),
    fecha_ingreso: props.empleado?.fecha_ingreso ?? '',
    curp: props.datosSensibles?.curp ?? '',
    rfc: props.datosSensibles?.rfc ?? '',
    nss: props.datosSensibles?.nss ?? '',
    fecha_nacimiento: props.datosSensibles?.fecha_nacimiento ?? '',
    domicilio: props.datosSensibles?.domicilio ?? '',
    contacto_emergencia_nombre:
        props.datosSensibles?.contacto_emergencia_nombre ?? '',
    contacto_emergencia_telefono:
        props.datosSensibles?.contacto_emergencia_telefono ?? '',
    contacto_emergencia_parentesco:
        props.datosSensibles?.contacto_emergencia_parentesco ?? '',
});

/** Puestos del departamento elegido (y los generales, sin departamento). */
const puestosDisponibles = computed(() =>
    formulario.departamento_id === ''
        ? props.opciones.puestos
        : props.opciones.puestos.filter(
              (puesto) =>
                  puesto.departamento_id === null ||
                  String(puesto.departamento_id) === formulario.departamento_id,
          ),
);

function guardar(): void {
    formulario
        .transform((datos) => {
            if (props.puedeCapturarDatosSensibles) {
                return datos;
            }

            const {
                curp: _curp,
                rfc: _rfc,
                nss: _nss,
                fecha_nacimiento: _fechaNacimiento,
                domicilio: _domicilio,
                contacto_emergencia_nombre: _contactoNombre,
                contacto_emergencia_telefono: _contactoTelefono,
                contacto_emergencia_parentesco: _contactoParentesco,
                ...generales
            } = datos;

            return generales;
        })
        .submit(props.empleado ? update(props.empleado.id) : store(), {
            preserveScroll: true,
        });
}

const claseInput = 'h-8 md:text-compacto';
const titulo = computed(() =>
    props.empleado ? `Editar ${props.empleado.nombre}` : 'Nuevo empleado',
);
</script>

<template>
    <Head :title="titulo" />

    <div class="flex flex-1 flex-col">
        <PageHeader :titulo="titulo" />

        <form
            class="flex max-w-4xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <section
                class="rounded-md border bg-surface"
                aria-labelledby="seccion-generales"
            >
                <h2
                    id="seccion-generales"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Datos generales
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-3">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Número de empleado"
                        :error="formulario.errors.numero_empleado"
                        :ayuda="
                            empleado
                                ? undefined
                                : 'Déjalo vacío para asignar el siguiente de la serie configurada.'
                        "
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.numero_empleado"
                            maxlength="30"
                            autocomplete="off"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'font-mono uppercase']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre(s)"
                        :error="formulario.errors.nombres"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.nombres"
                            maxlength="120"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Apellidos"
                        :error="formulario.errors.apellidos"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.apellidos"
                            maxlength="160"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Correo laboral"
                        :error="formulario.errors.correo_laboral"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.correo_laboral"
                            type="email"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Teléfono laboral"
                        :error="formulario.errors.telefono_laboral"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.telefono_laboral"
                            type="tel"
                            maxlength="30"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Fecha de ingreso"
                        :error="formulario.errors.fecha_ingreso"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha_ingreso"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                </div>
            </section>

            <section
                class="rounded-md border bg-surface"
                aria-labelledby="seccion-organizacion"
            >
                <h2
                    id="seccion-organizacion"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Organización y horario
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2">
                    <CampoFormulario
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
                            <option value="">Sin departamento</option>
                            <option
                                v-for="opcion in opciones.departamentos"
                                :key="opcion.valor"
                                :value="opcion.valor"
                            >
                                {{ opcion.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Puesto"
                        :error="formulario.errors.puesto_id"
                        opcional
                    >
                        <select
                            :id="id"
                            v-model="formulario.puesto_id"
                            :class="claseSelect"
                        >
                            <option value="">Sin puesto</option>
                            <option
                                v-for="opcion in puestosDisponibles"
                                :key="opcion.valor"
                                :value="opcion.valor"
                            >
                                {{ opcion.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Responsable directo"
                        :error="formulario.errors.jefe_id"
                        opcional
                    >
                        <select
                            :id="id"
                            v-model="formulario.jefe_id"
                            :class="claseSelect"
                        >
                            <option value="">Sin responsable</option>
                            <option
                                v-for="opcion in opciones.jefes"
                                :key="opcion.valor"
                                :value="opcion.valor"
                            >
                                {{ opcion.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Horario de trabajo"
                        :error="formulario.errors.horario_trabajo_id"
                        opcional
                    >
                        <select
                            :id="id"
                            v-model="formulario.horario_trabajo_id"
                            :class="claseSelect"
                        >
                            <option value="">Sin horario asignado</option>
                            <option
                                v-for="opcion in opciones.horarios"
                                :key="opcion.valor"
                                :value="opcion.valor"
                            >
                                {{ opcion.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id }"
                        etiqueta="Cuenta de usuario del ERP"
                        :error="formulario.errors.usuario_id"
                        ayuda="Opcional. Un empleado puede no tener cuenta; solo se listan cuentas internas sin empleado ligado."
                        opcional
                        class="sm:col-span-2"
                    >
                        <select
                            :id="id"
                            v-model="formulario.usuario_id"
                            :class="claseSelect"
                        >
                            <option value="">Sin cuenta</option>
                            <option
                                v-for="opcion in opciones.usuarios"
                                :key="opcion.valor"
                                :value="opcion.valor"
                            >
                                {{ opcion.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                </div>
            </section>

            <section
                v-if="puedeCapturarDatosSensibles"
                class="rounded-md border bg-surface"
                aria-labelledby="seccion-sensibles"
            >
                <h2
                    id="seccion-sensibles"
                    class="border-b px-4 py-2.5 text-compacto font-medium"
                >
                    Datos personales
                    <span class="ml-1 text-xs font-normal text-muted-foreground"
                        >Se guardan cifrados; cada consulta queda en la
                        bitácora.</span
                    >
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-3">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="CURP"
                        :error="formulario.errors.curp"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.curp"
                            maxlength="18"
                            autocomplete="off"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'font-mono uppercase']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="RFC"
                        :error="formulario.errors.rfc"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.rfc"
                            maxlength="15"
                            autocomplete="off"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'font-mono uppercase']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="NSS"
                        :error="formulario.errors.nss"
                        ayuda="11 dígitos."
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.nss"
                            inputmode="numeric"
                            maxlength="14"
                            autocomplete="off"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'font-mono']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Fecha de nacimiento"
                        :error="formulario.errors.fecha_nacimiento"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha_nacimiento"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Domicilio"
                        :error="formulario.errors.domicilio"
                        opcional
                        class="sm:col-span-2"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.domicilio"
                            rows="2"
                            maxlength="500"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Contacto de emergencia"
                        :error="formulario.errors.contacto_emergencia_nombre"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.contacto_emergencia_nombre"
                            maxlength="160"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Teléfono del contacto"
                        :error="formulario.errors.contacto_emergencia_telefono"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.contacto_emergencia_telefono"
                            type="tel"
                            maxlength="30"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Parentesco"
                        :error="
                            formulario.errors.contacto_emergencia_parentesco
                        "
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.contacto_emergencia_parentesco"
                            maxlength="60"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                </div>
            </section>
            <Aviso v-else tono="info">
                Los datos personales (CURP, RFC, NSS, domicilio y contacto de
                emergencia) solo los captura quien tiene permiso de datos
                sensibles.
            </Aviso>

            <div class="flex gap-2">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    {{ empleado ? 'Guardar cambios' : 'Dar de alta' }}
                </Button>
                <Button as-child variant="outline" size="sm">
                    <Link :href="empleado ? show(empleado.id) : index()"
                        >Cancelar</Link
                    >
                </Button>
            </div>
        </form>
    </div>
</template>
