<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import CampoFormulario from '@/components/admin/CampoFormulario.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { centavosAPesos } from '@/components/inventario/formato';
import {
    claseEncabezadoSeccion,
    claseInput,
    claseSeccion,
    claseSelect,
} from '@/components/maquinaria/presentacion';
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
} from '@/routes/admin/maquinaria/maquinas';
import type { BreadcrumbItem } from '@/types';
import type {
    MaquinaDatos,
    OpcionesFormularioMaquina,
} from '@/types/maquinaria';

const props = defineProps<{
    maquina: MaquinaDatos | null;
    opciones: OpcionesFormularioMaquina;
}>();

defineOptions({
    layout: (paginaProps: {
        maquina: { id: number; nombre: string } | null;
    }) => ({
        breadcrumbs: (paginaProps.maquina
            ? [
                  { title: 'Máquinas', href: index() },
                  {
                      title: paginaProps.maquina.nombre,
                      href: show(paginaProps.maquina.id),
                  },
                  { title: 'Editar', href: edit(paginaProps.maquina.id) },
              ]
            : [
                  { title: 'Máquinas', href: index() },
                  { title: 'Nueva máquina', href: create() },
              ]) satisfies BreadcrumbItem[],
    }),
});

function texto(valor: string | number | null | undefined): string {
    return valor === null || valor === undefined ? '' : String(valor);
}

function pesos(centavos: number | null | undefined): string {
    return centavos === null || centavos === undefined
        ? ''
        : centavosAPesos(String(centavos));
}

const m = props.maquina;

const formulario = useForm({
    codigo: m?.codigo ?? '',
    nombre: m?.nombre ?? '',
    tipo_maquina_id: texto(m?.tipo_maquina_id),
    marca: m?.marca ?? '',
    modelo: m?.modelo ?? '',
    numero_serie: m?.numero_serie ?? '',
    fecha_adquisicion: m?.fecha_adquisicion ?? '',
    costo_adquisicion: pesos(m?.costo_adquisicion_centavos),
    valor_residual: pesos(m?.valor_residual_centavos),
    vida_util_horas: texto(m?.vida_util_horas),
    garantia_hasta: m?.garantia_hasta ?? '',
    almacen_id: texto(m?.almacen_id),
    ubicacion: m?.ubicacion ?? '',
    usuario_id: texto(m?.usuario_id),
    empleado_id: texto(m?.empleado_id),
    horometro_inicial_horas: texto(m?.horometro_inicial_horas ?? '0'),
    potencia_watts: texto(m?.potencia_watts),
    factor_uso_potencia: texto(m?.factor_uso_potencia ?? '1'),
    costo_operativo_por_hora: m?.costo_operativo_centavos_por_hora
        ? centavosAPesos(m.costo_operativo_centavos_por_hora)
        : '',
    notas: m?.notas ?? '',
});

function guardar(): void {
    formulario.submit(props.maquina ? update(props.maquina.id) : store(), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="maquina ? `Editar ${maquina.nombre}` : 'Nueva máquina'" />

    <div class="flex flex-1 flex-col">
        <PageHeader
            :titulo="maquina ? `Editar ${maquina.nombre}` : 'Nueva máquina'"
            descripcion="Los costos y la vida útil alimentan la depreciación gerencial por hora y el costeo estándar."
        />

        <form
            class="flex max-w-4xl flex-col gap-6 px-4 py-6 md:px-6"
            novalidate
            @submit.prevent="guardar"
        >
            <section :class="claseSeccion" aria-labelledby="seccion-datos">
                <h2
                    id="seccion-datos"
                    :class="[
                        claseEncabezadoSeccion,
                        'text-compacto font-medium',
                    ]"
                >
                    Identificación
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-3">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Código"
                        :error="formulario.errors.codigo"
                        requerido
                    >
                        <Input
                            :id="id"
                            v-model="formulario.codigo"
                            maxlength="30"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'font-mono uppercase']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Nombre"
                        :error="formulario.errors.nombre"
                        requerido
                        class="sm:col-span-2"
                    >
                        <Input
                            :id="id"
                            v-model="formulario.nombre"
                            maxlength="160"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Tipo de máquina"
                        :error="formulario.errors.tipo_maquina_id"
                        requerido
                    >
                        <select
                            :id="id"
                            v-model="formulario.tipo_maquina_id"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseSelect"
                        >
                            <option value="" disabled>Selecciona…</option>
                            <option
                                v-for="tipo in opciones.tipos"
                                :key="tipo.valor"
                                :value="tipo.valor"
                            >
                                {{ tipo.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Marca"
                        :error="formulario.errors.marca"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.marca"
                            maxlength="120"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Modelo"
                        :error="formulario.errors.modelo"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.modelo"
                            maxlength="120"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Número de serie"
                        :error="formulario.errors.numero_serie"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.numero_serie"
                            maxlength="120"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'font-mono']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Responsable"
                        :error="formulario.errors.usuario_id"
                        opcional
                    >
                        <select
                            :id="id"
                            v-model="formulario.usuario_id"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseSelect"
                        >
                            <option value="">Sin responsable</option>
                            <option
                                v-for="usuario in opciones.responsables"
                                :key="usuario.valor"
                                :value="usuario.valor"
                            >
                                {{ usuario.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Operador responsable"
                        :error="formulario.errors.empleado_id"
                        opcional
                    >
                        <select
                            :id="id"
                            v-model="formulario.empleado_id"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseSelect"
                        >
                            <option value="">Sin operador asignado</option>
                            <option
                                v-for="empleado in opciones.empleados"
                                :key="empleado.valor"
                                :value="empleado.valor"
                            >
                                {{ empleado.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Almacén"
                        :error="formulario.errors.almacen_id"
                        opcional
                    >
                        <select
                            :id="id"
                            v-model="formulario.almacen_id"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseSelect"
                        >
                            <option value="">Sin almacén</option>
                            <option
                                v-for="almacen in opciones.almacenes"
                                :key="almacen.valor"
                                :value="almacen.valor"
                            >
                                {{ almacen.etiqueta }}
                            </option>
                        </select>
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Ubicación"
                        :error="formulario.errors.ubicacion"
                        ayuda="Área, mesa o estante."
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.ubicacion"
                            maxlength="160"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                </div>
            </section>

            <section :class="claseSeccion" aria-labelledby="seccion-costos">
                <h2
                    id="seccion-costos"
                    :class="[
                        claseEncabezadoSeccion,
                        'text-compacto font-medium',
                    ]"
                >
                    Adquisición, vida útil y consumo
                </h2>
                <div class="grid gap-4 p-4 sm:grid-cols-3">
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Fecha de adquisición"
                        :error="formulario.errors.fecha_adquisicion"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.fecha_adquisicion"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Costo de adquisición (MXN)"
                        :error="formulario.errors.costo_adquisicion"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.costo_adquisicion"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Valor residual (MXN)"
                        :error="formulario.errors.valor_residual"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.valor_residual"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Vida útil (horas)"
                        :error="formulario.errors.vida_util_horas"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.vida_util_horas"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Garantía hasta"
                        :error="formulario.errors.garantia_hasta"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.garantia_hasta"
                            type="date"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="claseInput"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Horómetro inicial (horas)"
                        :error="formulario.errors.horometro_inicial_horas"
                        ayuda="Horas acumuladas antes de registrarla en el sistema."
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.horometro_inicial_horas"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Consumo eléctrico nominal (W)"
                        :error="formulario.errors.potencia_watts"
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.potencia_watts"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Factor de uso de potencia"
                        :error="formulario.errors.factor_uso_potencia"
                        ayuda="Fracción de la potencia nominal usada en promedio (0 a 1)."
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.factor_uso_potencia"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Costo operativo por hora (MXN)"
                        :error="formulario.errors.costo_operativo_por_hora"
                        ayuda="Mantenimiento esperado por hora de uso; opcional."
                        opcional
                    >
                        <Input
                            :id="id"
                            v-model="formulario.costo_operativo_por_hora"
                            inputmode="decimal"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            :class="[claseInput, 'text-right tabular-nums']"
                        />
                    </CampoFormulario>
                    <CampoFormulario
                        v-slot="{ id, invalido, describedBy }"
                        etiqueta="Notas"
                        :error="formulario.errors.notas"
                        opcional
                        class="sm:col-span-3"
                    >
                        <Textarea
                            :id="id"
                            v-model="formulario.notas"
                            rows="3"
                            maxlength="2000"
                            :aria-invalid="invalido || undefined"
                            :aria-describedby="describedBy"
                            class="md:text-compacto"
                        />
                    </CampoFormulario>
                </div>
            </section>

            <div class="flex gap-2">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="formulario.processing"
                >
                    <Spinner v-if="formulario.processing" />
                    {{ maquina ? 'Guardar cambios' : 'Registrar máquina' }}
                </Button>
                <Button as-child variant="outline" size="sm">
                    <Link :href="maquina ? show(maquina.id) : index()"
                        >Cancelar</Link
                    >
                </Button>
            </div>
        </form>
    </div>
</template>
